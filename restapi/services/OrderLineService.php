<?php
// 20261105 CL/LH createOrderLine() adds a line only to an order of the endpoint's own types (orderHasArt()); any other order is "Order not found".
//                debitor/orderlines/ added lines to a purchase order for a user without the Kreditorordre right.
//                DECIMAL_FIELDS and INTEGER_FIELDS name the body's numbers for the endpoints' check, and the line's SQL casts the numbers and escapes the text.
//                A quote in positionNumber or vatFree added a second row to the INSERT, a line on any order.
// 20261105 CL/LH createOrderLine() stores the order's totals from its lines as the order's own screen does (OrderTotalsService::store()).
//                The header stayed at 0, so GET orders/, SQL and the Tilbud list showed 0 until someone opened the order.
//                The line and the totals are written under a lock on the order, so two lines added at once are both counted.
// 20261110 CL/LH The fiscal year for the line's VAT and the totals is api_current_fiscal_year(), the year the rest of the API works in.
//                The service's own lookup found no year when none covers today, so a POS følgevare was counted without its VAT.
// 20261207 CL/LH vatFree is stored as Saldi's own momsfri value, 'on' for a VAT-free line and '' otherwise (vatFreeValue()).
//                The API's 1 was stored as '1', which the purchase totals (OrderTotalsService, momsfri != 'on') and Saldi's screens read as a line with VAT.

require_once __DIR__ . '/../models/orderlines/OrderLineModel.php';
require_once __DIR__ . '/OrderTotalsService.php';

class OrderLineService 
{
    /**
     * Number fields of an order line body, English and Danish names (mapApiToDanish()), which the endpoints check with
     * BaseEndpoint::validateNumericFields() before createOrderLine(); insertNewOrderLine() casts them as well.
     */
    public const DECIMAL_FIELDS = ['quantity', 'antal', 'discount', 'rabat', 'percentage', 'procent', 'price', 'pris'];
    public const INTEGER_FIELDS = ['orderId', 'ordre_id', 'productId', 'vare_id', 'positionNumber', 'posnr'];

    private $regnaar;
    private $momssats;

    public function __construct() 
    {
        global $momssats;
        // The year covering today, else the newest open one (core/auth.php, which BaseEndpoint loads)
        $this->regnaar = (int) api_current_fiscal_year();
        $this->momssats = $momssats ?: 25.0;
    }

    /**
     * Map English property names to Danish database column names
     */
    private static function mapApiToDanish($data)
    {
        $mapping = [
            // Order line fields
            'orderId' => 'ordre_id',
            'productId' => 'vare_id',
            'sku' => 'varenr',
            'unit' => 'enhed',
            'description' => 'beskrivelse',
            'quantity' => 'antal',
            'discount' => 'rabat',
            'percentage' => 'procent',
            'price' => 'pris',
            'vatPrice' => 'vat_price',
            'costPrice' => 'kostpris',
            'vatFree' => 'momsfri',
            'vatRate' => 'momssats',
            'positionNumber' => 'posnr',
            'variantId' => 'variant_id',
            'accountingAccount' => 'bogf_konto',
            'vatAccount' => 'vat_account',
            'warehouse' => 'lager',
            'serialNumber' => 'serienr'
        ];
        
        $mappedData = new stdClass();
        
        // Map English properties to Danish, but keep Danish properties as-is for backward compatibility
        foreach ($data as $key => $value) {
            if (isset($mapping[$key])) {
                // Map English to Danish
                $mappedData->{$mapping[$key]} = $value;
            } else {
                // Keep original key (for backward compatibility with Danish names)
                $mappedData->{$key} = $value;
            }
        }
        
        return $mappedData;
    }

    /**
     * True when order $orderId exists and its type (ordrer.art) is one of $arts. The order lines endpoints serve only
     * their own module's orders: debitor/orderlines/ the sales side, creditor/orderlines/ the purchase side.
     *
     * @param mixed         $orderId Order id from the request; cast to int.
     * @param array<string> $arts    Order types the endpoint serves.
     * @return bool
     */
    public static function orderHasArt($orderId, array $arts)
    {
        $orderId = (int) $orderId;
        $r = ($orderId > 0) ? db_fetch_array(db_select("SELECT art FROM ordrer WHERE id = $orderId", __FILE__ . " linje " . __LINE__)) : false;
        return $r && in_array((string) $r['art'], $arts, true);
    }

    /**
     * Main function to create order line for REST API
     *
     * @param object        $data      Request body.
     * @param array<string> $orderArts Order types (ordrer.art) the calling endpoint serves; a line for any other order is
     *                                 refused as "Order not found".
     * @return array Result with success, data or message, and status_code on a refusal.
     */
    public function createOrderLine($data, array $orderArts)
    {
        try {
            // Map English field names to Danish
            $mappedData = self::mapApiToDanish($data);
            
            // Convert object to array for easier processing
            $params = (array) $mappedData;
            
            // Validate required fields
            if (empty($params['ordre_id'])) {
                return [
                    'success' => false, 
                    'message' => 'Missing required field: ordre_id (or orderId)',
                    'status_code' => 400
                ];
            }

            $orderId = (int) $params['ordre_id'];

            // Validate order exists, is one of this endpoint's order types, and status
            $orderInfo = self::orderHasArt($orderId, $orderArts) ? $this->getOrderInfo($orderId) : null;
            // Order not found, or another module's order
            if (!$orderInfo) {
                return [
                    'success' => false, 
                    'message' => 'Order not found',
                    'status_code' => 400
                ];
            }

            // Order status check
            if ($orderInfo['status'] >= 3) {
                return [
                    'success' => false, 
                    'message' => 'Cannot add lines to a posted order',
                    'status_code' => 400
                ];
            }

            // Set defaults
            $this->setDefaults($params);

            // Handle variant lookup if needed
            $variantInfo = null;
            if (!empty($params['varenr'])) {
                $variantInfo = $this->handleVariants($params['varenr']);
            }

            // Get product information
            $productInfo = null;
            if (!empty($params['vare_id']) || !empty($params['varenr'])) {
                $productInfo = $this->getProductInfo(
                    $params['vare_id'] ?? null, 
                    $params['varenr'] ?? null, 
                    $variantInfo
                );
            }

            // If no product found and no manual description, return error
            if (!$productInfo && empty($params['beskrivelse'])) {
                return [
                    'success' => false, 
                    'message' => 'Product not found and no description provided',
                    'status_code' => 400
                ];
            }

            // Calculate pricing
            $pricing = $this->calculatePricing($productInfo, $orderInfo, $params);

            // Create the order line
            $lineData = [
                'ordre_id' => $orderId,
                'productInfo' => $productInfo,
                'variantInfo' => $variantInfo,
                'pricing' => $pricing,
                'orderInfo' => $orderInfo,
                'params' => $params
            ];

            // The lock holds a second line for this order until this line and the totals that count it are committed
            transaktion('begin');
            db_select("SELECT id FROM ordrer WHERE id = $orderId FOR UPDATE", __FILE__ . " linje " . __LINE__);
            $result = $this->insertNewOrderLine($lineData);
            if ($result['success']) {
                OrderTotalsService::store($orderId, $this->regnaar);
            }
            transaktion($result['success'] ? 'commit' : 'rollback');

            if ($result['success']) {
                return [
                    'success' => true,
                    'data' => $result['data'],
                    'message' => 'Order line created successfully'
                ];
            } else {
                return ['success' => false, 'message' => $result['message']];
            }

        } catch (Exception $e) {
            return [
                'success' => false, 
                'message' => $e->getMessage(),
                'status_code' => 500
            ];
        }
    }

    private function setDefaults(&$params) 
    {
        $params['antal'] = $params['antal'] ?? 1;
        $params['procent'] = $params['procent'] ?? 100;
        $params['rabat'] = $params['rabat'] ?? 0;
        $params['momsfri'] = self::vatFreeValue($params['momsfri'] ?? '');
        $params['pris'] = $params['pris'] ?? 0;
    }

    /**
     * Saldi's own momsfri value for the API's vatFree: 'on' for a VAT-free line, '' otherwise, as the order screens store
     * it and every reader of ordrelinjer.momsfri expects (OrderTotalsService tests momsfri != 'on'). vatFree comes as a
     * JSON boolean, 0/1 or Saldi's 'on'; anything else is a line with VAT.
     *
     * @param mixed $vatFree
     * @return string 'on' or ''
     */
    public static function vatFreeValue($vatFree): string
    {
        if (is_bool($vatFree)) {
            return $vatFree ? 'on' : '';
        }
        $value = strtolower(trim((string) $vatFree));
        return ($value === 'on' || $value === 'true' || $value === '1') ? 'on' : '';
    }

    private function getOrderInfo($orderId) 
    {
        $qtxt = "SELECT ordrer.art, ordrer.status, ordrer.valutakurs, ordrer.afd, 
                 adresser.gruppe as debitorgruppe, adresser.rabatgruppe as debitorrabatgruppe 
                 FROM adresser, ordrer 
                 WHERE ordrer.id='$orderId' AND adresser.id=ordrer.konto_id";
                 
        $result = db_select($qtxt, __FILE__ . " linje " . __LINE__);
        
        if (!$result) {
            error_log("Get order info failed for order ID: $orderId");
            return null;
        }
        
        if ($r = db_fetch_array($result)) {
            return [
                'art' => $r['art'],
                'status' => $r['status'],
                'valutakurs' => $r['valutakurs'],
                'afd' => $r['afd'],
                'debitorgruppe' => $r['debitorgruppe'],
                'debitorrabatgruppe' => $r['debitorrabatgruppe']
            ];
        }
        return null;
    }

    private function handleVariants($varenr) 
    {
        if (!$varenr) return null;

        $varenr_up = db_escape_string(strtoupper((string) $varenr));
        
        $qtxt = "SELECT id, vare_id, variant_type FROM variant_varer WHERE upper(variant_stregkode) = '$varenr_up'";
        if (strlen($varenr) == 12 && is_numeric($varenr)) {
            $qtxt .= " OR variant_stregkode='0$varenr'";
        }

        if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
            return [
                'id' => $r['id'],
                'vare_id' => $r['vare_id'],
                'variant_type' => $r['variant_type']
            ];
        }
        
        return null;
    }

    private function getProductInfo($vare_id, $varenr, $variantInfo) 
    {
        if ($vare_id && $variantInfo) {
            $vare_id = $variantInfo['vare_id'];
        }

        $vare_id = (int) $vare_id;
        if ($vare_id) {
            $qtxt = "SELECT * FROM varer WHERE id = $vare_id";
        } elseif ($varenr) {
            $varenr_escaped = db_escape_string($varenr);
            $varenr_low = strtolower($varenr_escaped);
            $varenr_up = strtoupper($varenr_escaped);
            
            $qtxt = "SELECT * FROM varer WHERE 
                    lower(varenr) = '$varenr_low' OR upper(varenr) = '$varenr_up' 
                    OR lower(stregkode) = '$varenr_low' OR upper(stregkode) = '$varenr_up'";
            
            if (strlen($varenr) == 12 && is_numeric($varenr)) {
                $qtxt .= " OR stregkode='0$varenr'";
            }
        } else {
            return null;
        }

        if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
            return [
                'id' => $r['id'],
                'varenr' => $r['varenr'],
                'enhed' => $r['enhed'],
                'beskrivelse' => $r['beskrivelse'],
                'salgspris' => $r['salgspris'],
                'kostpris' => $r['kostpris'],
                'gruppe' => $r['gruppe']
            ];
        }

        return null;
    }

    private function calculatePricing($productInfo, $orderInfo, $params) 
    {
        $pricing = [
            'price' => $params['pris'] ?: ($productInfo ? $productInfo['salgspris'] : 0),
            'cost' => $productInfo ? $productInfo['kostpris'] : 0,
            'discount' => $params['rabat'] ?: 0,
            'vat_rate' => 0,
            'vat_account' => 0
        ];

        // Calculate VAT if not VAT-free
        if (!$params['momsfri'] && $productInfo) {
            $vatInfo = $this->calculateVAT($productInfo['gruppe']);
            $pricing['vat_rate'] = $vatInfo['rate'];
            $pricing['vat_account'] = $vatInfo['account'];
        }

        // Apply currency conversion
        if ($orderInfo['valutakurs'] && $orderInfo['valutakurs'] != 100) {
            $pricing['price'] = $pricing['price'] * 100 / $orderInfo['valutakurs'];
            $pricing['cost'] = $pricing['cost'] * 100 / $orderInfo['valutakurs'];
        }

        // Calculate VAT price
        if ($params['momsfri']) {
            $pricing['vat_price'] = $pricing['price'];
        } else {
            $pricing['vat_price'] = $pricing['price'] + ($pricing['price'] * $pricing['vat_rate'] / 100);
        }

        return $pricing;
    }

    private function calculateVAT($varegruppe) 
    {
        // Query 1: Get box4 from varegruppe
        $qtxt = "SELECT box4 FROM grupper WHERE art = 'VG' AND kodenr = '$varegruppe' AND fiscal_year = '{$this->regnaar}'";
        $result1 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
        
        if (!$result1) {
            error_log("VAT Query 1 failed: $qtxt");
            return ['account' => 0, 'rate' => $this->momssats];
        }
        
        if ($r = db_fetch_array($result1)) {
            $bogfkto = $r['box4'];
            
            if ($bogfkto) {
                // Query 2: Get moms from kontoplan
                $qtxt2 = "SELECT moms FROM kontoplan WHERE kontonr = '$bogfkto' AND regnskabsaar = '{$this->regnaar}'";
                $result2 = db_select($qtxt2, __FILE__ . " linje " . __LINE__);
                
                if (!$result2) {
                    error_log("VAT Query 2 failed: $qtxt2");
                    return ['account' => 0, 'rate' => $this->momssats];
                }
                
                if ($r2 = db_fetch_array($result2)) {
                    $momsCode = (int) substr($r2['moms'], 1);
                    if ($momsCode) {
                        // Query 3: Get VAT rate
                        $qtxt3 = "SELECT box1, box2 FROM grupper WHERE art = 'SM' AND kodenr = '$momsCode' AND fiscal_year = '{$this->regnaar}'";
                        $result3 = db_select($qtxt3, __FILE__ . " linje " . __LINE__);
                        
                        if (!$result3) {
                            error_log("VAT Query 3 failed: $qtxt3");
                            return ['account' => 0, 'rate' => $this->momssats];
                        }
                        
                        if ($r3 = db_fetch_array($result3)) {
                            return [
                                'account' => (int) $r3['box1'],
                                'rate' => (float) $r3['box2']
                            ];
                        }
                    }
                }
            }
        }

        return ['account' => 0, 'rate' => $this->momssats];
    }

    private function insertNewOrderLine($data) 
    {
        try {
            $orderId = $data['ordre_id'];
            $productInfo = $data['productInfo'];
            $variantInfo = $data['variantInfo'];
            $pricing = $data['pricing'];
            $params = $data['params'];

            // Get next position number
            $posnr = (int) $this->getNextPositionNumber($orderId, $params['posnr'] ?? null);

            // Build description
            $beskrivelse = $params['beskrivelse'] ?? ($productInfo ? $productInfo['beskrivelse'] : '');

            // Prepare values for insertion - handle NULL values properly
            $vare_id = $productInfo ? (int) $productInfo['id'] : 'NULL';
            $varenr = $productInfo ? $productInfo['varenr'] : ($params['varenr'] ?? '');
            $enhed = $productInfo ? $productInfo['enhed'] : ($params['enhed'] ?? '');
            $antal = $params['antal'];
            $procent = (float) $params['procent'];
            $momsfri = db_escape_string((string) $params['momsfri']);
            $variant_id = $variantInfo ? (int) $variantInfo['id'] : 'NULL';
            $orderId = (int) $orderId;
            $antalSql = (float) $antal;
            $rabat = (float) $pricing['discount'];
            $pris = (float) $pricing['price'];
            $vatPrice = (float) $pricing['vat_price'];
            $kostpris = (float) $pricing['cost'];
            $momssats = (float) $pricing['vat_rate'];
            $vatAccount = (int) $pricing['vat_account'];

            // Escape strings
            $beskrivelse = db_escape_string((string) $beskrivelse);
            $varenr = db_escape_string((string) $varenr);
            $enhed = db_escape_string((string) $enhed);

            // Insert the order line - use NULL for integer fields when no value
            $qtxt = "INSERT INTO ordrelinjer (
                ordre_id, vare_id, varenr, enhed, beskrivelse, antal, rabat, procent,
                pris, vat_price, kostpris, momsfri, momssats, posnr, vat_account, variant_id
            ) VALUES (
                $orderId, $vare_id, '$varenr', '$enhed', '$beskrivelse', $antalSql,
                $rabat, $procent, $pris, $vatPrice,
                $kostpris, '$momsfri', $momssats, $posnr,
                $vatAccount, $variant_id
            )";

            db_modify($qtxt, __FILE__ . " linje " . __LINE__);
            $qtxt = "SELECT id FROM ordrelinjer WHERE ordre_id = $orderId AND posnr = $posnr ORDER BY id DESC LIMIT 1";
            $result = db_select($qtxt, __FILE__ . " linje " . __LINE__);
            if (!$result) {
                error_log("Failed to insert order line: $qtxt");
                return ['success' => false, 'message' => 'Database error'];
            }
            $result = db_fetch_array($result);
            return [
                'success' => true,
                'data' => [
                    'id' => $result['id'],
                    'ordre_id' => $orderId,
                    'beskrivelse' => $beskrivelse,
                    'antal' => $antal,
                    'pris' => $pricing['price'],
                    'total' => $pricing['price'] * $antal
                ]
            ];

        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function getNextPositionNumber($orderId, $inputPosnr) 
    {
        if ($inputPosnr) {
            return $inputPosnr;
        }

        $qtxt = "SELECT MAX(posnr) as posnr FROM ordrelinjer WHERE ordre_id = '$orderId'";
        if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
            return ($r['posnr'] ?? 0) + 1;
        }

        return 1;
    }
}