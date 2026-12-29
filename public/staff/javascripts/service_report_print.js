// =============================================================
// SERVICE REPORT print format (SERVICE REPORT.xlsx layout + Terms)
// Two copies are stacked to fit on a single Letter page.
// =============================================================

// Verbatim from SERVICE REPORT.xlsx (line breaks collapsed; trailing artifacts dropped)
var SERVICE_REPORT_TERMS = [
    '1. 101 Repair Shop as Authorized Service Center shall not be liable for the loss/damage of this unit in the event of robbery fire ,typhoon or other natural calamities.',
    '2.101 Repair Shop will not  assume any liability arising from any fortuitous events caused or maybe caused to repaired units UNCLAIMED after due dates',
    '3.Units not claimed 7 days after notice of repair or from the last communication with the customer shall be charge a storage fee of PHP30.00 per day.',
    '4.Units not claimed after 3 consecutive notices to the customer shall be forfeited in favor of 101 Repair Shop w/out the need of notice to cover the cost of storage fee.Units will be disposed 15 days after the last notice.'
];

var SR_BLUE = '#1f4aa8';
var SR_RED = '#d71920';
var SR_GREEN = '#00a651';

var CELL = 'border:1px solid #000;padding:2px 4px;vertical-align:middle;font-size:10px;height:22px;overflow-wrap:anywhere;word-break:break-word;';
var LBL = CELL + 'font-weight:bold;';

// Some stored values were HTML-escaped more than once (e.g. "&amp;amp;#039;"), so decode before escaping.
function srDecode(s) {
    var prev;
    var i = 0;
    do {
        prev = s;
        s = s.replace(/&#0?39;/g, "'").replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
        i++;
    } while (s !== prev && i < 20);
    return s;
}

function srEsc(v) {
    return srDecode(String(v == null ? '' : v)).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function srDate(v) {
    if (!v || v === '0000-00-00') return '';
    var d = new Date(v);
    if (isNaN(d.getTime())) return srEsc(v);
    return srEsc(d.toLocaleDateString());
}

function srMoney(v) {
    var n = parseFloat(v);
    return (isNaN(n) ? 0 : n).toFixed(2);
}

function srCheckBox(label, checked, color) {
    return '<span style="display:inline-block;width:42px;height:20px;border:1px solid #000;vertical-align:middle;text-align:center;line-height:18px;font-weight:bold;font-size:12px;">' +
        (checked ? '&#10003;' : '&nbsp;') + '</span>' +
        '<span style="display:inline-block;vertical-align:middle;font-weight:bold;font-size:10px;margin:0 12px 0 4px;' + (color ? 'color:' + color + ';' : '') + '">' + label + '</span>';
}

// Build one SERVICE REPORT copy as HTML, matching the SERVICE REPORT layout.
function serviceReportCopy(report) {
    var r = report || {};

    var customer = srEsc(r.customer_name || '');
    var address = srEsc(r.customer_address || '');
    var tel = srEsc(r.customer_contact || '');
    var dealer = srEsc(r.dealer || '');
    var dop = srDate(r.dop);

    var applianceName = srEsc(r.appliance_name || '');
    var brand = srEsc(r.brand || r.appliance_brand || '');
    var product = srEsc(r.appliance_product || r.product || r.appliance_name || '');
    var modelNo = srEsc(r.appliance_model || r.model_no || '');
    var serialNo = srEsc(r.appliance_serial || r.serial_no || '');
    var dateIn = srDate(r.date_in);
    var datePulledOut = srDate(r.date_pulled_out);
    var dateRepaired = srDate(r.date_repaired);
    var dateDelivered = srDate(r.date_delivered);

    var complaint = srEsc(r.complaint || '');
    var finding = srEsc(r.findings || '');
    var remarks = srEsc(r.remarks || '');

    var location = r.location;
    if (typeof location === 'string') { try { location = JSON.parse(location); } catch (e) { location = []; } }
    if (!Array.isArray(location)) location = [];
    var inShop = location.indexOf('shop') !== -1;
    var inField = location.indexOf('field') !== -1;
    var inWarranty = location.indexOf('in_wty') !== -1;
    var outWarranty = location.indexOf('out_wty') !== -1;

    var parts = r.parts || r.Parts || [];
    if (!Array.isArray(parts)) parts = [];

    var partRows = parts.filter(function (p) {
        return p && (p.part_name || p.part_no || p.quantity);
    }).map(function (p) {
        var qty = p.quantity == null ? '' : p.quantity;
        var unitPrice = parseFloat(p.unit_price == null ? (p.price == null ? 0 : p.price) : p.unit_price) || 0;
        var amount = (parseFloat(qty) || 0) * unitPrice;
        return [srEsc(qty), srEsc(p.part_no || p.part_name || ''), srEsc(p.description || p.part_name || ''), srEsc(qty), srMoney(unitPrice), srMoney(amount)];
    });
    var minPartRows = 4;
    while (partRows.length < minPartRows) partRows.push(['&nbsp;', '', '', '', '', '']);

    // Charges stay blank until an amount is entered
    function srCharge(v) {
        var n = parseFloat(v);
        return isNaN(n) || n === 0 ? '' : n.toFixed(2);
    }
    var labor = srCharge(r.labor == null ? r.service_charge : r.labor);
    var partsCharge = srCharge(r.parts_total_charge);
    var transpo = srCharge(r.pullout_delivery);
    var total = srCharge(r.total_amount);

    // "Select staff" is the dropdown placeholder, not a real staff member
    function srStaff(v) {
        v = String(v == null ? '' : v).trim();
        return /^select staff$/i.test(v) ? '' : srEsc(v);
    }
    var receptionist = srStaff(r.receptionist);
    var supervisor = srStaff(r.manager);
    var technician = srStaff(r.technician);
    var releasedBy = srStaff(r.released_by);

    var NB = 'border:none;';

    // right column: label / value rows aligned with the left column
    function infoRow(label, value) {
        return '<td style="' + LBL + '">' + label + '</td><td style="' + CELL + 'word-break:break-all;">' + value + '</td>';
    }
    function chargeRow(label, value, bold, last) {
        var fw = (bold ? 'font-weight:bold;' : '') + 'height:30px;';
        return '<tr>' +
            '<td style="' + CELL + fw + 'border-top:none;border-bottom:' + (last ? '1px solid #000' : 'none') + ';border-right:none;">' + label + '</td>' +
            '<td style="' + CELL + fw + 'border-top:none;border-left:none;border-bottom:' + '2px solid #000' + ';text-align:right;">' + value + '</td>' +
            '</tr>';
    }
    var chargeInner =
        '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">' +
        '<colgroup><col style="width:44%"><col style="width:56%"></colgroup>' +
        chargeRow('LABOR/CHECK UP:', labor, false, false) +
        chargeRow('PARTS CHARGE:', partsCharge, false, false) +
        chargeRow('TRANSPO:', transpo, false, false) +
        chargeRow('TOTAL:', total, true, true) +
        '</table>';

    var partsBody = partRows.map(function (p) {
        return '<tr>' +
            '<td style="' + CELL + 'text-align:center;">' + p[0] + '</td>' +
            '<td style="' + CELL + '">' + p[1] + '</td>' +
            '<td style="' + CELL + '">' + p[2] + '</td>' +
            '<td style="' + CELL + 'text-align:center;">' + p[3] + '</td>' +
            '<td style="' + CELL + 'text-align:right;">' + p[4] + '</td>' +
            '<td style="' + CELL + 'text-align:right;">' + p[5] + '</td>' +
            '</tr>';
    }).join('');

    var terms = SERVICE_REPORT_TERMS.map(function (t) {
        return '<div>' + srEsc(t) + '</div>';
    }).join('');

    return '' +
        '<div class="sr-copy" style="font-family:Arial,sans-serif;color:#000;font-size:10px;margin-bottom:8px;padding-top:0.08in;">' +

        // header
        '<table style="width:100%;border-collapse:collapse;"><tr>' +
        '<td style="width:66%;text-align:center;font-weight:bold;font-size:12px;color:' + SR_BLUE + ';padding:0;">101 REPAIR SHOP</td>' +
        '<td style="width:34%;text-align:center;font-weight:bold;font-size:12px;padding:0;">SERVICE REPORT</td>' +
        '</tr></table>' +
        '<div style="width:66%;text-align:center;font-weight:bold;font-size:12px;color:#222;padding-top:1px;">AUTHORIZED SERVICE CENTER</div>' +
        '<div style="width:66%;text-align:center;font-weight:bold;font-size:12px;padding:1px 0;">5R BUILDING, PUROK SUAYBAGUIO, MAGUGPO NORTH, TAGUM CITY</div>' +
        '<div style="width:66%;text-align:center;font-weight:bold;font-size:12px;padding:1px 0 3px 0;">' +
        '<span style="color:' + SR_RED + ';">Cell #: 09559313860 (LG/TCL)</span> / <span style="color:' + SR_BLUE + ';">09059031383 (SAMSUNG/HAIER/KONZERT)</span></div>' +

        '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">' +
        '<colgroup><col style="width:6%"><col style="width:12%"><col style="width:18%"><col style="width:6%"><col style="width:11%"><col style="width:14%"><col style="width:17%"><col style="width:17%"></colgroup>' +

        // BRAND
        '<tr><td colspan="6" style="' + NB + '"></td>' + infoRow('BRAND', brand || applianceName) + '</tr>' +

        // SHOP / FIELD / IN WTY / OUT WTY  +  PRODUCT, MODEL NO.
        '<tr><td colspan="6" rowspan="2" style="' + NB + 'vertical-align:middle;white-space:nowrap;padding:0 4px;">' +
        srCheckBox('SHOP', inShop) + srCheckBox('FIELD', inField) + srCheckBox('IN WTY', inWarranty, SR_GREEN) + srCheckBox('OUT WTY', outWarranty, SR_RED) +
        '</td>' + infoRow('PRODUCT', product) + '</tr>' +
        '<tr>' + infoRow('MODEL NO.', modelNo) + '</tr>' +

        // CUSTOMER / SERIAL NO.
        '<tr><td colspan="2" style="' + LBL + '">CUSTOMER</td><td colspan="4" style="' + CELL + '">' + customer + '</td>' + infoRow('SERIAL NO.', serialNo) + '</tr>' +

        // ADDRESS / DATE IN
        '<tr><td colspan="2" style="' + LBL + '">ADDRESS</td><td colspan="4" style="' + CELL + '">' + address + '</td>' + infoRow('DATE IN', dateIn) + '</tr>' +

        // TEL / DOP / DEALER / DATE PULLED-OUT
        '<tr><td colspan="2" style="' + LBL + '">TEL. NO.</td><td style="' + CELL + '">' + tel + '</td>' +
        '<td colspan="2" style="' + CELL + '"><b>DOP:</b> ' + dop + '</td>' +
        '<td style="' + CELL + '"><b>DEALER:</b> ' + dealer + '</td>' + infoRow('DATE PULLED-OUT', datePulledOut) + '</tr>' +

        // COMPLAINT / CUST. Signature
        '<tr><td colspan="2" style="' + LBL + '">COMPLAINT</td><td colspan="4" style="' + CELL + '">' + complaint + '</td>' + infoRow('CUST. Signature', '&nbsp;') + '</tr>' +

        // FINDING / DATE REPAIRED
        '<tr><td colspan="2" style="' + LBL + '">FINDING</td><td colspan="4" style="' + CELL + '">' + finding + '</td>' + infoRow('DATE REPAIRED', dateRepaired) + '</tr>' +

        // REMARKS / DATE DELIVERED
        '<tr><td colspan="2" style="' + LBL + '">REMARKS</td><td colspan="4" style="' + CELL + '">' + remarks + '</td>' + infoRow('DATE DELIVERED', dateDelivered) + '</tr>' +

        // PARTS / CHARGE DETAILS
        '<tr><td colspan="6" style="' + LBL + '">PARTS</td><td colspan="2" style="' + LBL + '">CHARGE DETAILS:</td></tr>' +
        '<tr>' +
        '<td style="' + LBL + 'text-align:center;">QTY</td><td style="' + LBL + '">PART NO.</td><td style="' + LBL + '">DESCRIPTION</td>' +
        '<td style="' + LBL + 'text-align:center;">QTY</td><td style="' + LBL + 'text-align:right;">UNIT PRICE</td><td style="' + LBL + 'text-align:right;">AMOUNT</td>' +
        '<td colspan="2" rowspan="' + (partRows.length + 1) + '" style="border:1px solid #000;border-top:none;padding:0;vertical-align:top;">' + chargeInner + '</td></tr>' +
        partsBody +

        // signatories
        '<tr>' +
        '<td colspan="2" style="' + CELL + 'font-size:10px;"><b>RECEPTIONIST:</b> ' + receptionist + '</td>' +
        '<td style="' + CELL + 'font-size:10px;"><b>SUPERVISOR:</b> ' + supervisor + '</td>' +
        '<td colspan="2" style="' + CELL + 'font-size:10px;"><b>TECHNICIAN:</b> ' + technician + '</td>' +
        '<td colspan="2" style="' + CELL + 'font-size:10px;"><b style="color:' + SR_RED + ';">RELEASED BY:</b> ' + releasedBy + '</td>' +
        '<td style="' + CELL + 'font-size:10px;"><b>CUSTOMER SIGNATURE:</b></td>' +
        '</tr>' +
        '</table>' +

        // TERMS AND CONDITION
        '<div style="width:84%;margin-top:2px;font-size:8px;line-height:1.1;">' +
        '<div>TERMS AND CONDITION:</div>' + terms + '</div>' +

        '</div>';
}

// Build the full printable SERVICE REPORT (two copies on one page, like SERVICE REPORT.xlsx).
function buildServiceReportHtml(report, copies) {
    copies = copies == null ? 2 : copies;
    var out = '<div class="sr-report-copies" style="background:#fff;color:#000;font-family:Arial,sans-serif;">';
    for (var i = 0; i < copies; i++) {
        out += serviceReportCopy(report);
    }
    out += '</div>';
    return out;
}
