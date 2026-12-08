<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// 20261112 LOE SST-967 Pins the gate, the sag workflow, the order and history bindings and the refusal.
// 20261113 LOE SST-967 Pins that only a copy or a credit note inherits the case customer's card.
// 20261124 LOE SST-967 Pins master's orderTextLookupHtml() on the library rows, after the merge with #1096.
// 20261208 CL/MMR MB-178 Merge: debitor/ordre.php includes online.php with __DIR__, and its customer rewrite and fill-in are handlers in orderCustomerActions.php.
//                 The checks find the page's calls of those handlers and the fill-in's case check.
//
//                  includes/online.php refuses a page when the user's character at the page's $modulnr
//                  position is below '1'. The first term of that condition used to be ($rettigheder), so
//                  an EMPTY rights string made the whole condition false and every page that sets
//                  $modulnr opened by address - 510 of 528 users at the reporting customer have such a
//                  string. The pages are session-gated and cannot be included from a test, so the rule is
//                  read out of the source, the way ReadonlyMenuTest does for MB-62.
//
// History:

final class EmptyRightsGateTest extends TestCase
{
    /**
     * Read the rights gate out of includes/online.php.
     *
     * @return string The source of the file.
     */
    private static function onlineSource(): string
    {
        $path = __DIR__ . '/../../../includes/online.php';
        $code = @file_get_contents($path);
        self::assertNotFalse($code, 'cannot read includes/online.php');

        return (string)$code;
    }

    /**
     * Return the line that decides whether a page is refused, or the empty string when it is not found.
     *
     * The condition is computed once, in $no_module_right, and both the navigation stack decision and the
     * refusal read it. Searching for the line that assigns it keeps this test pointed at the real gate even
     * though the same substr() check used to appear in the nav_push() call as well.
     *
     * @return string The line that computes $no_module_right.
     */
    private static function gateLine(): string
    {
        $code = self::onlineSource();
        $start = strpos($code, '$no_module_right = ');
        if ($start === false) {
            return '';
        }
        // The statement spans two lines; take it up to its terminating semicolon.
        $end = strpos($code, ';', (int)$start);
        if ($end === false) {
            return '';
        }

        return (string)preg_replace('/\s+/', ' ', substr($code, (int)$start, (int)$end - (int)$start));
    }

    /**
     * An empty rights string must not switch the gate off.
     *
     * @return void
     */
    public function testAnEmptyRightsStringIsReadAsNoRights(): void
    {
        $line = self::gateLine();
        self::assertNotSame('', $line, 'the rights gate is still there');

        // The statement must be exactly the module test and the character test, with no rights-presence term.
        self::assertMatchesRegularExpression(
            '/^\$no_module_right = \(\$modulnr\) && \(substr\(\(string\)\$rettigheder, \(int\)\$modulnr, 1\) < \'1\'\)$/',
            $line,
            'the gate is the module test plus the character test, and an empty rights string is read as no rights'
        );
        // '0' is what the Mit Salg session rows carry. The gate must NOT special-case it: a session row
        // with '0' would then reach every module page, which is a shop account reading the ledger. The one
        // page those sessions need opens itself instead (lager/labelprint.php, pinned below).
        self::assertStringNotContainsString("!== '0'", $line, 'the gate has no Mit Salg exception of its own');
    }

    /**
     * The refusal is #1033's shared one, and an admitted page is not sent through the role gate.
     *
     * @return void
     */
    public function testTheRefusalEndsTheRequestAndOffersAWayBack(): void
    {
        $code = self::onlineSource();
        $start = strpos($code, "substr((string)\$rettigheder, (int)\$modulnr, 1) < '1'");
        self::assertNotFalse($start, 'the gate is present');

        $end = strpos($code, '}', (int)strpos($code, 'perm_refuse(', $start));
        $body = (string)substr($code, (int)$start, (int)$end - (int)$start);

        // One refusal for both gates (20261103): the module gate answers as the role gate does - HTTP 403, the
        // audit entry, a JSON body to scripts and the way back to Oversigt.
        self::assertStringContainsString("include_once(__DIR__ . '/permissions.php');", $body,
            'the shared refusal is available');
        self::assertStringContainsString("perm_refuse('modulnr ' . (int) \$modulnr,", $body,
            'the module gate refuses through it, naming the module');
        self::assertStringContainsString("\$_SERVER['REQUEST_URI']", $body, 'and the request that was stopped');
        self::assertStringNotContainsString('tekstboks(', $body, 'no refusal box of its own');
        self::assertStringNotContainsString('8465|', $body, 'and no no-rights text of its own');
        // The Phase 3 gate runs after it, and an admitted case or Mit Salg page is not put through it: the role
        // model has no craft-right exception to express.
        // The role gate still runs for every request; a page the exception admitted reaches it as 'any', the key
        // for every logged-in user, so the new gate keeps deciding and the exception is expressed in its vocabulary.
        self::assertStringContainsString('perm_enforce_request(', $code, 'the role gate runs for every request');
        self::assertStringContainsString("\$sst967_admitted = (\$no_module_right && \$sag_workflow_allowed) || \$mysale_label_ok;", $code,
            'and only a request the exception admitted is decided as any');
        self::assertStringContainsString("\$sst967_admitted ? 'any' :", $code, 'a module-right user keeps the declared key');
    }

    /**
     * A sag workflow page runs on the craft right, and only on a request it has proven.
     *
     * @return void
     */
    public function testASagWorkflowPageRunsOnTheCraftRight(): void
    {
        $code = self::onlineSource();
        $start = strpos($code, '$sag_workflow_allowed = ');
        self::assertNotFalse($start, 'the exception is computed next to the gate');
        $block = substr($code, (int)$start, 6000);

        self::assertStringContainsString('$sag_workflow_page', $block, 'the page declares that it belongs to the workflow');
        // The check runs in the gate, because that is where the tenant database is open.
        self::assertStringContainsString('select konto_id from sager where id =', $block, 'the case is resolved');
        self::assertStringContainsString("\$_GET['konto_id'] = \$wf_customer;", $block,
            'and the customer comes from the case, not from the request');
        self::assertStringContainsString('select sag_id, konto_id from ordrer where id =', $block,
            'a link to an order is traced back to its case and customer');
        // The order decides the case: a request that names a different case must not borrow it.
        self::assertStringContainsString('$wf_order_sag = $wf_row ? (int) $wf_row[\'sag_id\'] : 0;', $block,
            'the order\'s own case is read');
        self::assertStringContainsString(
            '$wf_sag = (!$wf_order_sag || ($wf_sag && $wf_sag !== $wf_order_sag)) ? 0 : $wf_order_sag;',
            $block,
            'and a case that disagrees, or an order with no case, drops the exception'
        );
        self::assertStringContainsString('unset($wf_row, $wf_sag, $wf_order, $wf_order_sag, $wf_order_konto, $wf_customer, $wf_selectors, $wf_source, $wf_selector, $wf_hist_id);', $block,
            'the temporaries are cleaned up with the others');
        // Every order the request names is checked, not only the one that decided the case: the page takes its
        // id from id or ordre_id on the GET or on the POST, and a valid id= with another id= in the body was a
        // way to reach the case's page and write on an order outside it.
        self::assertStringContainsString("foreach (array(array(\$_GET, 'id'), array(\$_POST, 'id'), array(\$_GET, 'ordre_id'), array(\$_POST, 'ordre_id')) as \$wf_source)", $block,
            'every order selector in the request is collected');
        self::assertStringContainsString('$wf_selectors[(int) $wf_source[0][$wf_source[1]]] = true;', $block,
            'and each one that is a number is checked');
        // The page reassigns its id from ordre_id and from kundeordnr as well as from id, and it writes to
        // that id, so every selector in the request has to name an order of the same case.
        self::assertStringContainsString("array(\$_GET, 'ordre_id')", $block, 'an ordre_id in the address is resolved too');
        self::assertStringContainsString("array(\$_POST, 'ordre_id')", $block, 'and one in the POST');
        self::assertStringContainsString('select max(id) as id from ordrer where kundeordnr =', $block,
            'kundeordnr is not an id, so the order it selects is looked up');
        self::assertStringContainsString('foreach (array_keys($wf_selectors) as $wf_selector) {', $block,
            'and each of them is checked against the admitted case');
        self::assertStringContainsString("if (!\$wf_row || (int) \$wf_row['sag_id'] !== \$wf_sag || (int) \$wf_row['konto_id'] !== \$wf_customer) {", $block,
            'an order of another case drops the exception');
        // debitor/ordre.php saves with $_POST['konto_id'], so the GET alone is not enough.
        self::assertStringContainsString("\$_POST['konto_id'] = \$wf_customer;", $block,
            'the save path is pinned to the case customer too');
        // The GET pin is only for a NEW order: with an order id in the request the order owns its customer,
        // and pinning the GET value makes the page take its "skift kontonr" branch and rewrite that order.
        self::assertStringContainsString('if (!$wf_order) {', $block, 'the GET pin is limited to a new order');
        self::assertMatchesRegularExpression(
            '/if \(!\$wf_order\) \{\s*\$_GET\[\'konto_id\'\] = \$wf_customer;\s*\}\s*\$_POST\[\'konto_id\'\] = \$wf_customer;/',
            $block,
            'the GET pin is alone in the condition and the POST pin follows outside it'
        );
        // The page needs to know which case admitted it, or it cannot check the orders it loads.
        self::assertStringContainsString('$sag_workflow_case_id = $wf_sag;', $block,
            'the admitted case is exported for the page');
        self::assertStringContainsString('select id from sager where konto_id =', $block,
            'a customer history needs a case for that customer');
        // The history page saves on $_POST['id'] and deletes a history row by its id, so both are pinned to
        // the customer the request proved, and only when the craft right is what admits the page.
        self::assertStringContainsString("\$_POST['id'] = \$wf_konto;", $block,
            'the customer the save path files on is pinned too');
        self::assertStringContainsString('select id from historik where id =', $block,
            'and a history row named by the request must belong to that customer');
        self::assertStringContainsString("array(\$_POST, 'historik_id')", $block, 'the POST selector is checked as well');
        $histScoped = (string)@file_get_contents(__DIR__ . '/../../../debitor/historikkort.php');
        self::assertStringContainsString("delete from historik where id = \$historik_id and konto_id = '\$id'", $histScoped,
            'the delete is scoped to the customer');
        self::assertStringContainsString("WHERE id = {\$inputs['historik_id']} AND konto_id = {\$inputs['id']}", $histScoped,
            'and so is the update');
        self::assertStringContainsString("substr((string)\$sag_rettigheder, 2, 1)", $block,
            'the right it uses is the one the Sager pages ask for');

        self::assertStringContainsString('if ($no_module_right && !$sag_workflow_allowed && !$mysale_label_ok)',
            $code, 'the refusal asks for all three: no module right, no workflow request, no Mit Salg proof');

        // The order page: the case must exist and the customer comes from it, not from the request.
        $ordre = @file_get_contents(__DIR__ . '/../../../debitor/ordre.php');
        self::assertNotFalse($ordre, 'cannot read debitor/ordre.php');
        self::assertStringContainsString("\$sag_workflow_page = 'sag';", (string)$ordre, 'the order page declares the workflow');
        self::assertStringContainsString('$sag_workflow_sag', (string)$ordre, 'and passes the case it was asked for');
        self::assertStringContainsString('$sag_workflow_order', (string)$ordre, 'and the order, for a link that only carries one');
        self::assertStringContainsString('$sag_workflow_konto', (string)$ordre, 'and the customer the address names, so the gate can check it');
        self::assertLessThan(strpos((string)$ordre, "include(__DIR__ . '/../includes/online.php');"),
            strpos((string)$ordre, "\$sag_workflow_page = 'sag';"),
            'the declaration is there before online.php reads it');

        // The history page: only a customer the company has a case for.
        $hist = @file_get_contents(__DIR__ . '/../../../debitor/historikkort.php');
        self::assertNotFalse($hist, 'cannot read debitor/historikkort.php');
        self::assertStringContainsString("\$sag_workflow_page = 'customer';", (string)$hist, 'the history page declares it too');
        self::assertStringContainsString('$sag_workflow_konto', (string)$hist, 'and passes the customer it was asked for');
        // The history queries compare konto_id with the id directly, so the page reads it as a number.
        self::assertStringContainsString("\$id = (int)\$_GET['konto_id'];",
            (string)$hist, 'the customer id the page uses is a number');
        self::assertStringContainsString("'id' => (int)(\$post['id'] ?? 0)", (string)$hist,
            'and so is the one the save path reads');
        self::assertStringContainsString("'historik_id' => (int)(\$post['historik_id'] ?? 0)", (string)$hist,
            'and the history row it updates');
    }

    /**
     * The Mit Salg label page opens itself, and only for that session.
     *
     * mysale/mylabel.php and mysale/mysale.php create their session row with rettigheder = '0', and a shop
     * account must not reach the ledger, so the exception belongs here rather than in the gate.
     *
     * @return void
     */
    public function testTheLabelPageOpensForTheMitSalgSessionOnly(): void
    {
        // The page only declares itself; the gate holds the proof, because it has the tenant connection.
        $label = @file_get_contents(__DIR__ . '/../../../lager/labelprint.php');
        self::assertNotFalse($label, 'cannot read lager/labelprint.php');
        self::assertStringContainsString('$mysale_label_page = true;', (string)$label, 'the label page declares itself');
        self::assertStringContainsString('insert into online', (string)$label,
            'and creates the row Mit Salg deleted before the print window opened (MB-157 owns the credential)');
        self::assertLessThan(
            strpos((string)$label, 'include("../includes/online.php");'),
            strpos((string)$label, '$mysale_label_page = true;'),
            'and does so before including online.php'
        );

        $code = self::onlineSource();
        $start = strpos($code, '$mysale_label_ok = false;');
        self::assertNotFalse($start, 'the gate proves the Mit Salg session');
        $cond = substr($code, (int)$start, 600);
        self::assertStringContainsString('$mysale_label_page', $cond, 'only for a page that asked for it');
        self::assertStringContainsString("(string)\$online_rights === '0'", $cond, 'with the placeholder rights');
        self::assertStringContainsString("\$brugernavn !== 'booking'", $cond, 'not the internal booking account');
        self::assertStringContainsString('select id from brugere where brugernavn =', $cond,
            'and only for an account with no brugere row, which is what a shop account is');
        self::assertStringContainsString('$mysale_label_ok = !$mysale_row;', $cond, 'the proof is the missing row');
        self::assertStringContainsString('if ($no_module_right && !$sag_workflow_allowed && !$mysale_label_ok)',
            $code, 'and the refusal honours it');
    }

    /**
     * The order page checks every order it loads or saves against the admitted case.
     *
     * The order id can arrive as id, ordre_id, kundeordnr, one of the tekst lookups or on the POST, and the
     * page reassigns it more than once, so the check runs before the first write that uses it and again
     * immediately before the two big writes.
     *
     * @return void
     */
    public function testTheOrderPageKeepsEveryOrderInsideItsCase(): void
    {
        $ordre = (string)@file_get_contents(__DIR__ . '/../../../debitor/ordre.php');
        self::assertNotFalse($ordre, 'cannot read debitor/ordre.php');

        self::assertStringContainsString('function sag_workflow_order_ok($order_id)', $ordre, 'there is one check');
        self::assertStringContainsString("select sag_id from ordrer where id = '", $ordre, 'it reads the order\'s case');
        self::assertStringContainsString('function sag_workflow_refuse()', $ordre, 'and one refusal');
        // A page-created order belongs to the case by construction and is never refused.
        self::assertStringContainsString('$sst967_created_order = (int) $id;', $ordre, 'the created order is remembered');
        self::assertStringContainsString('(int)$sst967_created_order === (int)$order_id', $ordre,
            'and is always allowed');

        self::assertSame(5, substr_count($ordre, 'if ($id && !sag_workflow_order_ok($id)) {'),
            'the check also runs in the two handlers that write from the POST id alone');

        // The page takes its order id from id or ordre_id, on the GET or on the POST, and an empty id= must not
        // hide an ordre_id, so the declaration reads the first one that is a number.
        self::assertStringContainsString("array(\$_GET, 'id'), array(\$_POST, 'id'), array(\$_GET, 'ordre_id'), array(\$_POST, 'ordre_id')",
            $ordre, 'every selector the page reads is handed to the gate');
        self::assertStringContainsString("is_numeric(\$sst967_value)", $ordre,
            'and an empty value cannot hide the next selector');
        self::assertStringContainsString("\$sst967_selector_bad = true;", $ordre,
            'a value that is not a number is recorded as malformed');
        $gate = (string)@file_get_contents(__DIR__ . '/../../../includes/online.php');
        self::assertStringContainsString("\$wf_order_konto !== \$wf_customer", $gate,
            'the gate also requires the order to belong to the case customer');
        self::assertStringContainsString("\$wf_row['konto_id'] !== \$wf_customer", $gate,
            'and every other selector the request names, not only the one that decided the case');
        self::assertStringNotContainsString('$ordre_id_for_sku', $ordre,
            'the porto line uses the inserted id, never a lookup by order number');
        self::assertStringContainsString('if ($sku != null && $sst967_inserted_id) {', $ordre,
            'and is skipped when the connection could not report the id');
        self::assertStringContainsString("if (\$no_module_right) {\n\t\t\t\t\t\t\$sag_workflow_case_id = \$wf_sag;", $gate,
            'and exports the case to the page only for a user without the module right');
        $copyBind = strpos($ordre, "if (\$sag_workflow_case_id) {\n\t\$sag_id = (int)\$sag_workflow_case_id;");
        $createCall = strpos($ordre, '$id = opret_ordre(');
        self::assertNotFalse($copyBind, 'the page case is replaced by the admitted one');
        self::assertNotFalse($createCall, 'the create call is still there');
        self::assertLessThan($createCall, $copyBind, 'and the replacement happens before the order is created');
        $ref = (string)@file_get_contents(__DIR__ . '/../../../includes/ordrefunc.php');
        self::assertStringContainsString("if (!\$sag_id) \$sag_id = if_isset(\$_GET['sag_id']);", $ref,
            'the create helper lets the caller case win over the request');
        self::assertStringContainsString("if (!\$sag_id) \$sag_id = (int) ifset(\$_GET, 'sag_id', 0);", $ref,
            'and the copy helper does the same');
        self::assertStringContainsString('function ordretekst_print_safe($tekst)', $ref,
            'the text view has one escaper');
        self::assertStringContainsString("htmlspecialchars((string) \$tekst, ENT_QUOTES | ENT_SUBSTITUTE, \$charset)", $ref,
            'which escapes everything in the install charset');
        self::assertStringContainsString("nl2br(orderTextLookupHtml((string) \$r['tekst'], \$db_encode))", $ref,
            'and the library rows use the lookup helper master added (LATIN9-safe), not the case escaper');
        self::assertStringContainsString("\$sag_id = (int)\$sag_workflow_case_id;", $ordre, 'the copy is bound to the admitted case');
        self::assertStringContainsString('$order_customer = false;', $ordre,
            'the customer the copy reads is chosen once, so the case customer and a posted kontonr cannot drift apart');
        // The card arm belongs to the flow that inherits a header - a copy and a credit note - and not to the
        // page's ordinary save, where the posted header is what the user typed.
        $inherit = strpos($ordre,
            "\$sst967_inherit_header = \$sag_workflow_case_id && (strstr(\$b_submit, 'Kopi') || strstr(\$b_submit, 'Kred'));");
        self::assertNotFalse($inherit, 'a copy or a credit note is what inherits the card');
        self::assertStringContainsString("if (\$sst967_inherit_header) {", $ordre, 'and only that arm reads it');
        // A plain save that posts no name is filled from the case's customer too: the kontonr in the request
        // must not decide whose card lands on the case's order.
        self::assertStringContainsString("} elseif (!\$firmanavn) {", $ordre,
            'the empty-name fallback belongs to the case customer as well');
        self::assertSame(2, substr_count($ordre, '$order_customer = $wf_case_card;'),
            'both the copy and the empty-name fallback take the card the case resolved');
        $case_query = strpos($ordre, "select konto_id from sager where id = '\$sag_workflow_case_id'");
        self::assertNotFalse($case_query, 'the case customer is looked up at all');
        self::assertLessThan((int)$case_query, (int)$inherit,
            'the decision comes before the lookup, so an ordinary save never reaches it');
        self::assertStringContainsString("} elseif (\$kontonr && !\$firmanavn) {", $ordre,
            'the posted-kontonr lookup is the fallback, not the source, when the exception admits the page');
        // Precedence this depends on: the case arm comes first and the kontonr arm is an elseif, so a case id
        // can never reach the request's customer even when the body carries a name.
        $case_arm = strpos($ordre, '$order_customer = false;');
        $kontonr_arm = strpos($ordre, "} elseif (\$kontonr && !\$firmanavn) {");
        self::assertNotFalse($case_arm, 'the customer is resolved once, before the mapping');
        self::assertNotFalse($kontonr_arm, 'and the request fallback is a separate arm');
        self::assertLessThan((int)$kontonr_arm, (int)$case_arm,
            'the case customer is resolved ahead of the posted-kontonr arm');
        self::assertStringContainsString("if (\$row = \$order_customer) {", $ordre,
            'and both sources fill the same block, so the phone and delivery fields come along');
        self::assertStringContainsString("if (empty(\$phone)) \$phone = \$row['tlf'];", $ordre,
            'the phone follows the customer the copy belongs to');
        self::assertStringContainsString("\$lev_firmanavn = db_escape_string(\$row['lev_firmanavn']);", $ordre,
            'and so does the delivery address');
        self::assertStringContainsString("\$kontonr = db_escape_string(\$row['kontonr']);", $ordre,
            'the number the copy stores is the record\'s, not the posted one');
        self::assertStringContainsString("if (!\$wf_case_card) {\n\t\t\t\tsag_workflow_refuse();", $ordre,
            'a case without a customer card is refused on a copy rather than filled from the request');
        self::assertStringContainsString("select * from adresser where id = '\$konto_id' and art='D'", $ordre,
            'and the case customer is read from its address row');
        // The shared text library is behind the module right on every read, including the two copy handlers.
        self::assertStringContainsString("the batch copies the same shared library, so the same rule applies before its first read", $ordre,
            'the batch copy of stored texts needs the Ordre right');
        self::assertSame(1, substr_count($ordre, 'copying a stored text is reading the shared library'), 'and so does the single text');
        // A case with no debtor card has no address to pin, so the save is refused rather than taking the request's.
        self::assertStringContainsString('A case with no debtor card has no address to pin', $ordre,
            'a save with no case card is refused');
        self::assertSame(2, substr_count($ordre, 'if (!$wf_card) {'), 'at both mail writes');
        // A credit reference must sit on an order of the case's customer, not only in the case.
        self::assertStringContainsString("ordrer.konto_id = '\" . (int) \$sst967_kred_card['id'] . \"'", $ordre,
            'the credit reference is bound to the case customer');
        $hist = @file_get_contents(__DIR__ . '/../../../debitor/historikkort.php');
        self::assertNotFalse($hist, 'cannot read debitor/historikkort.php');
        self::assertStringContainsString("(\$_GET['konto_id'] ?? '') !== '' ? \$_GET['konto_id'] : (\$_GET['id'] ?? 0)", (string)$hist,
            'the history gate and page normalise the customer the same way');
        // Identity is atomic under the exception: the number the order is filed on and the address its mail
        // goes to come from the case card on every admitted request, not only on a copy.
        self::assertStringContainsString("\$kontonr = db_escape_string(\$wf_case_card['kontonr']);", $ordre,
            'the number comes from the case card on every admitted request');
        self::assertStringContainsString("\$email = db_escape_string(\$wf_case_card['email']);", $ordre,
            'and so does the address the invoice mail goes to');
        // The page's notes are read by the customer id the gate proved, never by a number in the request.
        self::assertStringContainsString("select notes from adresser where id = '\" . (int) \$konto_id . \"' and art = 'D'", $ordre,
            'notes belong to the order\'s customer row');
        // The customer directory and the shared text library are not part of case work.
        $lookup = @file_get_contents(__DIR__ . '/../../../includes/orderFuncIncludes/accountLookup.php');
        self::assertNotFalse($lookup, 'cannot read includes/orderFuncIncludes/accountLookup.php');
        self::assertStringContainsString("if (!empty(\$GLOBALS['sag_workflow_case_id'])) {", (string)$lookup,
            'the customer lookup is refused for an admitted page');
        $ref = @file_get_contents(__DIR__ . '/../../../includes/ordrefunc.php');
        self::assertNotFalse($ref, 'cannot read includes/ordrefunc.php');
        self::assertStringContainsString("perm_refuse('tekstopslag for case '", (string)$ref,
            'and so is the shared text library');
        // The page's own refusal is the gate's refusal, so it carries 403, the audit entry and JSON.
        self::assertStringContainsString("perm_refuse('sag workflow ' . (int) \$sag_workflow_case_id", $ordre,
            'the page refuses through the shared refusal');
        self::assertStringContainsString("\$sag_workflow_order = -1;", $ordre,
            'a malformed order selector makes the gate refuse the request instead of ignoring it');
        self::assertStringContainsString("\$sag_workflow_sag = -1;", $ordre,
            'and so does a malformed case id');
        self::assertStringContainsString("\$linje_id = array(\$linje_id);", $ordre,
            'a single posted line id is wrapped so the filter sees it');
        self::assertStringContainsString("\$kred_linje_id = array(\$kred_linje_id);", $ordre,
            'and so is a single posted credit reference');
        self::assertStringContainsString("select konto_id from sager where id = '\$sag_workflow_case_id'", $ordre,
            'the copy is bound to the admitted case customer after the kontonr lookup');
        self::assertStringContainsString("if (\$sag_workflow_case_id && \$tekst_sag_id !== (int) \$sag_workflow_case_id) {", $ordre,
            'and the case text uses the integer it checked');
        self::assertStringContainsString("if (substr((string)\$rettigheder, (int)\$modulnr, 1) >= '1') {", $ordre,
            'a user without the Ordre right skips the shared library insert');
        self::assertStringContainsString("\$tekst_id = (int) if_isset(\$_GET, NULL, 'tekst_id')", $ordre,
            'the library text id is read as a number');
        self::assertStringContainsString("\$linjetekster_id = (int) \$linjetekster;", $ordre,
            'and so is every posted library id');
        self::assertStringContainsString("\$qtxt .= \$sag_workflow_case_id ? \",sag_id\" : \"\";", $ordre,
            'an order created from a case page carries the case');
        self::assertStringContainsString("\$sst967_created_order = (int) \$id;", $ordre,
            'and is remembered as created');
        self::assertStringContainsString("select id from ordrelinjer where ordre_id = '\$id'", $ordre,
            'and a posted line id of another order is dropped');
        self::assertStringContainsString("\$linje_id[\$sst967_k] = (int) \$sst967_v;", $ordre,
            'the posted line id is stored as the integer it was checked as');
        self::assertStringContainsString("\$kred_linje_id[\$sst967_k] = (int) \$sst967_v;", $ordre,
            'and so is the posted credit-line reference');
        self::assertStringContainsString("select ordrelinjer.id from ordrelinjer, ordrer where ordrelinjer.ordre_id = ordrer.id", $ordre,
            'and a posted credit-line reference must be a line of the admitted case');
        // Clearing the tenant's price-list flags is not case work, so the handler needs the Ordre right.
        $plGuard = strpos($ordre, "substr((string)\$rettigheder, (int)\$modulnr, 1) < '1'");
        $plWrite = strpos($ordre, "UPDATE grupper SET box4 = ''");
        self::assertNotFalse($plGuard, 'the price-list handler has a rights check');
        self::assertNotFalse($plWrite, 'the price-list write is still there');
        self::assertLessThan($plWrite, $plGuard, 'and the check runs before it clears the flags');
        $histFile = (string)@file_get_contents(__DIR__ . '/../../../debitor/historikkort.php');
        self::assertStringContainsString("\$id = (int)\$id;", $histFile, 'updateOprettet() casts the id it writes with');
        self::assertStringContainsString("select * from historik where id = '\$historik_id' and konto_id = '\$id'", $histFile,
            'the row the form is filled from is scoped to the customer too');
        self::assertStringContainsString('SELECT id FROM historik WHERE id = {$inputs[\'historik_id\']} AND konto_id = {$inputs[\'id\']}', $histFile,
            'an update only proceeds for a row of the customer');
        self::assertStringContainsString('if (!empty($sanitizedInputs[\'historik_id\']) && !$historikId) {', $histFile,
            'and a refused selection is not reported as a saved one');
        self::assertStringContainsString('$owned = db_fetch_array(db_select("SELECT id FROM historik WHERE id = {$sanitizedInputs[\'historik_id\']} AND konto_id = {$sanitizedInputs[\'id\']}"', $histFile,
            'and the row is checked before the creation date is written');

        $firstWrite = strpos($ordre, 'if (isset($_GET[\'vis_lev_addr\']) && $id) {');
        $guard = strpos($ordre, 'if ($id && !sag_workflow_order_ok($id)) {');
        self::assertNotFalse($firstWrite, 'the first order write is still there');
        self::assertNotFalse($guard, 'the check itself is still there');
        self::assertLessThan($firstWrite, $guard, 'the check runs before the first write that uses the id');

        // MB-178: the customer rewrite and the fill-in are named handlers in orderIncludes/orderCustomerActions.php; the page calls them.
        $pinWrite = strpos($ordre, 'orderMoveToCustomer($moveOrderId');
        self::assertNotFalse($pinWrite, 'the customer rewrite is still there');
        $guardBeforePin = strpos($ordre, 'if ($id && !sag_workflow_order_ok($id)) {', (int)$firstWrite);
        self::assertNotFalse($guardBeforePin, 'the check before the customer rewrite is still there');
        self::assertLessThan($pinWrite, $guardBeforePin, 'the check runs again before the customer rewrite');

        // The delivery-address endpoint writes from the POST id before the page reaches any check of its own.
        self::assertStringContainsString('if (!sag_workflow_order_ok($clear_id)) {', $ordre,
            'the delivery-address endpoint checks the id in the body on its own');
        self::assertLessThan(
            strpos($ordre, "UPDATE ordrer SET lev_navn=''"),
            strpos($ordre, 'if (!sag_workflow_order_ok($clear_id)) {'),
            'and does so before it clears that address'
        );

        $saveWrite = strpos($ordre, 'orderFillInCustomer($fillOrderId');
        self::assertNotFalse($saveWrite, 'the save write is still there');
        $guardBeforeSave = strpos($ordre, 'if ($id && !sag_workflow_order_ok($id)) {', (int)$saveWrite);
        self::assertNotFalse($guardBeforeSave, 'the check before the save write is still there');
        $saveCallEnd = strpos($ordre, "\n\t});\n", (int)$saveWrite);
        self::assertNotFalse($saveCallEnd, 'the fill-in call still ends after its callback');
        self::assertLessThan($saveCallEnd, $guardBeforeSave, 'and is handed to the fill-in as its $beforeFill');
        $actions = (string)@file_get_contents(__DIR__ . '/../../../debitor/orderIncludes/orderCustomerActions.php');
        $fill = strpos($actions, 'function orderFillInCustomer(');
        self::assertNotFalse($fill, 'the fill-in handler is still there');
        $fillUpdate = strpos($actions, "update ordrer set kontonr='", (int)$fill);
        $fillCheck = strpos($actions, '$beforeFill();', (int)$fill);
        self::assertNotFalse($fillUpdate, 'the fill-in update is still there');
        self::assertNotFalse($fillCheck, 'the fill-in still runs $beforeFill');
        self::assertLessThan($fillUpdate, $fillCheck,
            'which runs the check once more before the save write');
    }

    /**
     * A refused page must not enter the navigation stack.
     *
     * online.php records the request in the nav stack before the rights gate runs, so without this the
     * refused address stays on the stack and a back link on a later page returns to it.
     *
     * @return void
     */
    public function testARefusedPageNeverReachesTheNavStack(): void
    {
        // The gate sits above the user-settings block now, so a refused page exits before nav_push() runs.
        $code = self::onlineSource();
        $refusal = strpos($code, 'if ($no_module_right && !$sag_workflow_allowed && !$mysale_label_ok)');
        $push = strpos($code, 'nav_push(null,');
        self::assertNotFalse($refusal, 'the refusal is there');
        self::assertNotFalse($push, 'the page is still pushed onto the nav stack');
        self::assertLessThan($push, $refusal, 'the refusal runs before the push, so a refused page is never recorded');
        // perm_refuse() answers and exits inside includes/permissions.php, so the gate cannot return into the push.
        self::assertStringContainsString('perm_refuse(', substr($code, (int)$refusal, 400), 'and it answers through the shared refusal');
    }

    /**
     * The gate must stay out of the pages that have no module number.
     *
     * Pages with $modulnr unset or 0 are not gated, which is why the six MB-63 pages need their own
     * check: this fix closes the empty-rights bypass, not the missing $modulnr.
     *
     * @return void
     */
    public function testPagesWithoutAModuleNumberStayOutsideTheGate(): void
    {
        $line = self::gateLine();
        self::assertStringContainsString('($modulnr) &&', $line, 'the module test comes first, so 0 and unset are skipped');

        // Evidence for the boundary: these pages set no $modulnr, so this gate never fires for them.
        foreach (array('/finans/saft.php', '/finans/regnskabbasis.php', '/finans/kontospec.php') as $relative) {
            $code = @file_get_contents(__DIR__ . '/../../..' . $relative);
            self::assertNotFalse($code, 'cannot read ' . $relative);
            self::assertStringNotContainsString('$modulnr', (string)$code, $relative . ' sets no module number, so MB-63 still owns it');
        }
    }
}
