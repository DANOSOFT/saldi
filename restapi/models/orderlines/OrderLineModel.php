<?php
// 20261105 CL/LH Line and order ids are cast to int, so "5 OR 1=1" in ?order_id= no longer lists the lines of every order, whatever its type.
//                save() casts the numbers it writes, as the line INSERT in OrderLineService does.
// 20261207 CL/LH vatFree reads Saldi's own momsfri value: 1 for 'on' (and for the '1' the API stored before), 0 otherwise; (int) 'on' gave 0 for every VAT-free line.

class OrderLineModel
{
    private $id;
    private $ordre_id;
    private $vare_id;
    private $varenr;
    private $enhed;
    private $beskrivelse;
    private $antal;
    private $rabat;
    private $rabatart;
    private $procent;
    private $pris;
    private $vat_price;
    private $kostpris;
    private $momsfri;
    private $momssats;
    private $posnr;
    private $variant_id;
    private $bogf_konto;
    private $vat_account;
    private $lager;
    private $serienr;
    private $kontonr;

    public function __construct($id = null)
    {
        if ($id !== null) {
            $this->loadFromId($id);
        }
    }

    private function loadFromId($id)
    {
        $id = (int) $id;
        $qtxt = "SELECT * FROM ordrelinjer WHERE id = $id";
        $q = db_select($qtxt, __FILE__ . " linje " . __LINE__);

        if ($r = db_fetch_array($q)) {
            $this->id = (int)$r['id'];
            $this->ordre_id = (int)$r['ordre_id'];
            $this->vare_id = $r['vare_id'] ? (int)$r['vare_id'] : null;
            $this->varenr = $r['varenr'];
            $this->enhed = $r['enhed'];
            $this->beskrivelse = $r['beskrivelse'];
            $this->antal = (float)$r['antal'];
            $this->rabat = (float)$r['rabat'];
            $this->rabatart = $r['rabatart'];
            $this->procent = (float)$r['procent'];
            $this->pris = (float)$r['pris'];
            $this->vat_price = (float)$r['vat_price'];
            $this->kostpris = (float)$r['kostpris'];
            $momsfri = strtolower(trim((string)$r['momsfri']));
            $this->momsfri = ($momsfri === 'on' || (int)$momsfri) ? 1 : 0;
            $this->momssats = (float)$r['momssats'];
            $this->posnr = (int)$r['posnr'];
            $this->variant_id = $r['variant_id'] ? (int)$r['variant_id'] : null;
            $this->bogf_konto = $r['bogf_konto'];
            $this->vat_account = $r['vat_account'] ? (int)$r['vat_account'] : null;
            $this->lager = $r['lager'];
            $this->serienr = $r['serienr'];
            return true;
        }
        return false;
    }

    public function save()
    {
        if ($this->id) {
            // Update existing line
            $qtxt = "UPDATE ordrelinjer SET 
                beskrivelse = '" . db_escape_string($this->beskrivelse) . "',
                antal = " . (float) $this->antal . ",
                rabat = " . (float) $this->rabat . ",
                pris = " . (float) $this->pris . ",
                vat_price = " . (float) $this->vat_price . ",
                kostpris = " . (float) $this->kostpris . ",
                procent = " . (float) $this->procent . "
                WHERE id = " . (int) $this->id;

            $q = db_modify($qtxt, __FILE__ . " linje " . __LINE__);

            return explode("\t", $q)[0] == "0";
        }
        return false;
    }

    /* public function delete()
    {
        if (!$this->id) {
            return false;
        }

        // check if status is less than 2
        $qtxt = "SELECT status FROM ordre WHERE id = $this->ordre_id";
        $q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
        if ($q) {
            $r = db_fetch_array($q);
            if ($r['status'] >= 2) {
                return false; // Cannot delete line if order status is 2 or higher
            }
        } else {
            return false; // Order not found
        }

        $qtxt = "DELETE FROM ordrelinjer WHERE id = $this->id";
        $q = db_modify($qtxt, __FILE__ . " linje " . __LINE__);
        return explode("\t", $q)[0] == "0";
    } */

    public static function getByOrderId($orderId)
    {
        $orderId = (int) $orderId;
        $qtxt = "SELECT id FROM ordrelinjer WHERE ordre_id = $orderId ORDER BY posnr";
        $q = db_select($qtxt, __FILE__ . " linje " . __LINE__);

        $items = [];
        while ($r = db_fetch_array($q)) {
            $items[] = new OrderLineModel($r['id']);
        }
        return $items;
    }

    public function toArray()
    {
        return [
            'id' => $this->id,
            'orderId' => $this->ordre_id,
            'productId' => $this->vare_id,
            'sku' => $this->varenr,
            'unit' => $this->enhed,
            'description' => $this->beskrivelse,
            'quantity' => $this->antal,
            'discount' => $this->rabat,
            'discountType' => $this->rabatart,
            'percentage' => $this->procent,
            'price' => $this->pris,
            'vatPrice' => $this->vat_price,
            'costPrice' => $this->kostpris,
            'vatFree' => $this->momsfri,
            'vatRate' => $this->momssats,
            'posNo' => $this->posnr,
            'variantId' => $this->variant_id,
            'bogfKonto' => $this->bogf_konto,
            'vatAccount' => $this->vat_account,
            'lager' => $this->lager,
            'serialNo' => $this->serienr
        ];
    }

    // Getters
    public function getId() { return $this->id; }
    public function getOrdreId() { return $this->ordre_id; }
    public function getVareId() { return $this->vare_id; }
    public function getVarenr() { return $this->varenr; }
    public function getBeskrivelse() { return $this->beskrivelse; }
    public function getAntal() { return $this->antal; }
    public function getPris() { return $this->pris; }
    public function getRabat() { return $this->rabat; }

    // Setters
    public function setAntal($antal) { $this->antal = $antal; }
    public function setPris($pris) { $this->pris = $pris; }
    public function setRabat($rabat) { $this->rabat = $rabat; }
    public function setBeskrivelse($beskrivelse) { $this->beskrivelse = $beskrivelse; }
}