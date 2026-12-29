<?php
/**
 * SERVICE REPORT print rendering (SERVICE REPORT.xlsx layout + Terms and Condition).
 * Two copies are stacked to fit on a single Letter page.
 */

const SR_PRINT_BLUE  = '#1f4aa8';
const SR_PRINT_RED   = '#d71920';
const SR_PRINT_GREEN = '#00a651';

// Some stored values were HTML-escaped more than once (e.g. "&amp;amp;#039;"), so decode before escaping.
function srPrintEsc($text): string
{
    $s = (string)($text ?? '');
    for ($i = 0; $i < 20; $i++) {
        $decoded = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($decoded === $s) break;
        $s = $decoded;
    }
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function srPrintDate($v): string
{
    if (empty($v) || $v === '0000-00-00') return '';
    $ts = strtotime((string)$v);
    return $ts ? date('m/d/Y', $ts) : srPrintEsc($v);
}

function srPrintMoney($v): string
{
    return number_format((float)($v ?? 0), 2);
}

function srPrintCheckBox(string $label, bool $checked, string $color = ''): string
{
    return '<span style="display:inline-block;width:42px;height:20px;border:1px solid #000;vertical-align:middle;text-align:center;line-height:18px;font-weight:bold;font-size:12px;">'
        . ($checked ? '&#10003;' : '&nbsp;') . '</span>'
        . '<span style="display:inline-block;vertical-align:middle;font-weight:bold;font-size:10px;margin:0 12px 0 4px;' . ($color !== '' ? 'color:' . $color . ';' : '') . '">' . $label . '</span>';
}

function srPrintServiceReportTerms(): array
{
    // Verbatim from SERVICE REPORT.xlsx (line breaks collapsed; trailing artifacts dropped)
    return [
        '1. 101 Repair Shop as Authorized Service Center shall not be liable for the loss/damage of this unit in the event of robbery fire ,typhoon or other natural calamities.',
        '2.101 Repair Shop will not  assume any liability arising from any fortuitous events caused or maybe caused to repaired units UNCLAIMED after due dates',
        '3.Units not claimed 7 days after notice of repair or from the last communication with the customer shall be charge a storage fee of PHP30.00 per day.',
        '4.Units not claimed after 3 consecutive notices to the customer shall be forfeited in favor of 101 Repair Shop w/out the need of notice to cover the cost of storage fee.Units will be disposed 15 days after the last notice.',
    ];
}

function renderServiceReportCopy(array $r): string
{
    $CELL = 'border:1px solid #000;padding:2px 4px;vertical-align:middle;font-size:10px;height:22px;overflow-wrap:anywhere;word-break:break-word;';
    $LBL  = $CELL . 'font-weight:bold;';
    $NB   = 'border:none;';

    $customer = srPrintEsc($r['customer_name'] ?? '');
    $address  = srPrintEsc($r['customer_address'] ?? '');
    $tel      = srPrintEsc($r['customer_contact'] ?? '');
    $dealer   = srPrintEsc($r['dealer'] ?? '');
    $dop      = srPrintDate($r['dop'] ?? '');

    $applianceName = srPrintEsc($r['appliance_name'] ?? '');
    $brand     = srPrintEsc($r['brand'] ?? $r['appliance_brand'] ?? '');
    $product   = srPrintEsc($r['appliance_product'] ?? $r['product'] ?? $r['appliance_name'] ?? '');
    $modelNo   = srPrintEsc($r['appliance_model'] ?? $r['model_no'] ?? '');
    $serialNo  = srPrintEsc($r['appliance_serial'] ?? $r['serial_no'] ?? '');
    $dateIn    = srPrintDate($r['date_in'] ?? '');
    $dateOut   = srPrintDate($r['date_pulled_out'] ?? '');
    $dateRep   = srPrintDate($r['date_repaired'] ?? '');
    $dateDel   = srPrintDate($r['date_delivered'] ?? '');

    $complaint = srPrintEsc($r['complaint'] ?? '');
    $finding   = srPrintEsc($r['findings'] ?? '');
    $remarks   = srPrintEsc($r['remarks'] ?? '');

    $location = $r['location'] ?? [];
    if (is_string($location)) {
        $decoded = json_decode($location, true);
        $location = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($location)) $location = [];
    $inShop  = in_array('shop', $location, true);
    $inField = in_array('field', $location, true);
    $inWarranty = in_array('in_wty', $location, true);
    $outWarranty = in_array('out_wty', $location, true);

    $parts = $r['Parts'] ?? $r['parts'] ?? [];
    if (!is_array($parts)) $parts = [];
    $partRows = [];
    foreach ($parts as $p) {
        if (empty($p['part_name']) && empty($p['part_no']) && empty($p['quantity'])) continue;
        $qty = $p['quantity'] ?? '';
        $unitPrice = (float)($p['unit_price'] ?? $p['price'] ?? 0);
        $amount = ((float)$qty ?: 0) * $unitPrice;
        $partRows[] = [
            srPrintEsc($qty),
            srPrintEsc($p['part_no'] ?? $p['part_name'] ?? ''),
            srPrintEsc($p['description'] ?? $p['part_name'] ?? ''),
            srPrintEsc($qty),
            srPrintMoney($unitPrice),
            srPrintMoney($amount),
        ];
    }
    while (count($partRows) < 4) {
        $partRows[] = ['&nbsp;', '', '', '', '', ''];
    }

    // Charges stay blank until an amount is entered
    $charge = function ($v): string {
        return (float)$v == 0 ? '' : number_format((float)$v, 2);
    };
    $labor = $charge($r['labor'] ?? $r['service_charge'] ?? 0);
    $partsCharge = $charge($r['parts_total_charge'] ?? 0);
    $transpo = $charge($r['pullout_delivery'] ?? 0);
    $total = $charge($r['total_amount'] ?? 0);

    // "Select staff" is the dropdown placeholder, not a real staff member
    $staff = function ($v): string {
        $v = trim((string)($v ?? ''));
        return strcasecmp($v, 'Select staff') === 0 ? '' : srPrintEsc($v);
    };
    $receptionist = $staff($r['receptionist'] ?? '');
    $supervisor   = $staff($r['manager'] ?? '');
    $technician   = $staff($r['technician'] ?? '');
    $releasedBy   = $staff($r['released_by'] ?? '');

    $infoRow = function (string $label, string $value) use ($LBL, $CELL): string {
        return '<td style="' . $LBL . '">' . $label . '</td><td style="' . $CELL . 'word-break:break-all;">' . $value . '</td>';
    };
    $chargeRow = function (string $label, string $value, bool $bold, bool $last) use ($CELL): string {
        $fw = ($bold ? 'font-weight:bold;' : '') . 'height:22px;';
        return '<tr>'
            . '<td style="' . $CELL . $fw . 'border-top:none;border-bottom:' . ($last ? '1px solid #000' : 'none') . ';border-right:none;">' . $label . '</td>'
            . '<td style="' . $CELL . $fw . 'border-top:none;border-left:none;border-bottom:2px solid #000;text-align:right;">' . $value . '</td>'
            . '</tr>';
    };

    $chargeInner =
        '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">'
        . '<colgroup><col style="width:44%"><col style="width:56%"></colgroup>'
        . $chargeRow('LABOR/CHECK UP:', $labor, false, false)
        . $chargeRow('PARTS CHARGE:', $partsCharge, false, false)
        . $chargeRow('TRANSPO:', $transpo, false, false)
        . $chargeRow('TOTAL:', $total, true, true)
        . '</table>';

    $partsBody = '';
    foreach ($partRows as $p) {
        $partsBody .= '<tr>'
            . '<td style="' . $CELL . 'text-align:center;">' . $p[0] . '</td>'
            . '<td style="' . $CELL . '">' . $p[1] . '</td>'
            . '<td style="' . $CELL . '">' . $p[2] . '</td>'
            . '<td style="' . $CELL . 'text-align:center;">' . $p[3] . '</td>'
            . '<td style="' . $CELL . 'text-align:right;">' . $p[4] . '</td>'
            . '<td style="' . $CELL . 'text-align:right;">' . $p[5] . '</td>'
            . '</tr>';
    }

    $termsHtml = '';
    foreach (srPrintServiceReportTerms() as $t) {
        $termsHtml .= '<div>' . srPrintEsc($t) . '</div>';
    }

    $checkRow = srPrintCheckBox('SHOP', $inShop) . srPrintCheckBox('FIELD', $inField)
        . srPrintCheckBox('IN WTY', $inWarranty, SR_PRINT_GREEN) . srPrintCheckBox('OUT WTY', $outWarranty, SR_PRINT_RED);

    return ''
        . '<div class="sr-copy" style="font-family:Arial,sans-serif;color:#000;font-size:10px;margin:0 0 8px;padding-top:0.08in;page-break-inside:avoid;break-inside:avoid;">'

        . '<table style="width:100%;border-collapse:collapse;"><tr>'
        . '<td style="width:66%;text-align:center;font-weight:bold;font-size:12px;color:' . SR_PRINT_BLUE . ';padding:0;">101 REPAIR SHOP</td>'
        . '<td style="width:34%;text-align:center;font-weight:bold;font-size:12px;padding:0;">SERVICE REPORT</td>'
        . '</tr></table>'
        . '<div style="width:66%;text-align:center;font-weight:bold;font-size:12px;color:#222;padding-top:1px;">AUTHORIZED SERVICE CENTER</div>'
        . '<div style="width:66%;text-align:center;font-weight:bold;font-size:12px;padding:1px 0;">5R BUILDING, PUROK SUAYBAGUIO, MAGUGPO NORTH, TAGUM CITY</div>'
        . '<div style="width:66%;text-align:center;font-weight:bold;font-size:12px;padding:1px 0 3px 0;">'
        . '<span style="color:' . SR_PRINT_RED . ';">Cell #: 09559313860 (LG/TCL)</span> / <span style="color:' . SR_PRINT_BLUE . ';">09059031383 (SAMSUNG/HAIER/KONZERT)</span></div>'

        . '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">'
        . '<colgroup><col style="width:6%"><col style="width:12%"><col style="width:18%"><col style="width:6%"><col style="width:11%"><col style="width:14%"><col style="width:17%"><col style="width:17%"></colgroup>'

        . '<tr><td colspan="6" style="' . $NB . '"></td>' . $infoRow('BRAND', $brand !== '' ? $brand : $applianceName) . '</tr>'

        . '<tr><td colspan="6" rowspan="2" style="' . $NB . 'vertical-align:middle;white-space:nowrap;padding:0 4px;">' . $checkRow . '</td>'
        . $infoRow('PRODUCT', $product) . '</tr>'
        . '<tr>' . $infoRow('MODEL NO.', $modelNo) . '</tr>'

        . '<tr><td colspan="2" style="' . $LBL . '">CUSTOMER</td><td colspan="4" style="' . $CELL . '">' . $customer . '</td>' . $infoRow('SERIAL NO.', $serialNo) . '</tr>'
        . '<tr><td colspan="2" style="' . $LBL . '">ADDRESS</td><td colspan="4" style="' . $CELL . '">' . $address . '</td>' . $infoRow('DATE IN', $dateIn) . '</tr>'

        . '<tr><td colspan="2" style="' . $LBL . '">TEL. NO.</td><td style="' . $CELL . '">' . $tel . '</td>'
        . '<td colspan="2" style="' . $CELL . '"><b>DOP:</b> ' . $dop . '</td>'
        . '<td style="' . $CELL . '"><b>DEALER:</b> ' . $dealer . '</td>' . $infoRow('DATE PULLED-OUT', $dateOut) . '</tr>'

        . '<tr><td colspan="2" style="' . $LBL . '">COMPLAINT</td><td colspan="4" style="' . $CELL . '">' . $complaint . '</td>' . $infoRow('CUST. Signature', '&nbsp;') . '</tr>'
        . '<tr><td colspan="2" style="' . $LBL . '">FINDING</td><td colspan="4" style="' . $CELL . '">' . $finding . '</td>' . $infoRow('DATE REPAIRED', $dateRep) . '</tr>'
        . '<tr><td colspan="2" style="' . $LBL . '">REMARKS</td><td colspan="4" style="' . $CELL . '">' . $remarks . '</td>' . $infoRow('DATE DELIVERED', $dateDel) . '</tr>'

        . '<tr><td colspan="6" style="' . $LBL . '">PARTS</td><td colspan="2" style="' . $LBL . '">CHARGE DETAILS:</td></tr>'
        . '<tr>'
        . '<td style="' . $LBL . 'text-align:center;">QTY</td><td style="' . $LBL . '">PART NO.</td><td style="' . $LBL . '">DESCRIPTION</td>'
        . '<td style="' . $LBL . 'text-align:center;">QTY</td><td style="' . $LBL . 'text-align:right;">UNIT PRICE</td><td style="' . $LBL . 'text-align:right;">AMOUNT</td>'
        . '<td colspan="2" rowspan="' . (count($partRows) + 1) . '" style="border:1px solid #000;border-top:none;padding:0;vertical-align:top;">' . $chargeInner . '</td></tr>'
        . $partsBody

        . '<tr>'
        . '<td colspan="2" style="' . $CELL . 'font-size:10px;"><b>RECEPTIONIST:</b> ' . $receptionist . '</td>'
        . '<td style="' . $CELL . 'font-size:10px;"><b>SUPERVISOR:</b> ' . $supervisor . '</td>'
        . '<td colspan="2" style="' . $CELL . 'font-size:10px;"><b>TECHNICIAN:</b> ' . $technician . '</td>'
        . '<td colspan="2" style="' . $CELL . 'font-size:10px;"><b style="color:' . SR_PRINT_RED . ';">RELEASED BY:</b> ' . $releasedBy . '</td>'
        . '<td style="' . $CELL . 'font-size:10px;"><b>CUSTOMER SIGNATURE:</b></td>'
        . '</tr>'
        . '</table>'

        . '<div style="width:84%;margin-top:2px;font-size:8px;line-height:1.1;">'
        . '<div>TERMS AND CONDITION:</div>' . $termsHtml . '</div>'

        . '</div>';
}

function renderServiceReportHtml(array $data, int $copies = 2): string
{
    $out = '<div class="sr-report-copies" style="background:#fff;color:#000;font-family:Arial,sans-serif;">';
    for ($i = 0; $i < $copies; $i++) {
        $out .= renderServiceReportCopy($data);
    }
    $out .= '</div>';
    return $out;
}
