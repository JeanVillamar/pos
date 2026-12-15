/*=============================================
POS money rules, mirrored from cms/controllers/pos.helper.php
(pos_discounted_subtotal, pos_line_tax, pos_calculate_order): every amount is
rounded to cents PER LINE and the order totals are sums of those cents, so the
total shown to the cashier is the one the server recomputes at checkout.
=============================================*/

// PHP round($v, 2): half away from zero, after pre-rounding to 15 significant digits
function posRound2(value) {
  var scaled = Number((Math.abs(Number(value)) * 100).toPrecision(15));
  var cents = Math.round(scaled) / 100;
  return value < 0 ? -cents : cents;
}

function posLineSubtotal(price, qty, discountPercent) {
  return posRound2(Number(price) * Number(qty) * (1 - Number(discountPercent) / 100));
}

function posLineTax(subtotal, taxRate) {
  return posRound2(Number(subtotal) * (Number(taxRate) / 100));
}

// lines: [{price, qty, discount (%), taxRate (%)}] -> {subtotal, tax, total, lines: [{subtotal, tax}]}
function posOrderTotals(lines) {
  var sumSubtotal = 0;
  var sumTax = 0;
  var out = [];

  lines.forEach(function (line) {
    var subtotal = posLineSubtotal(line.price, line.qty, line.discount);
    var tax = posLineTax(subtotal, line.taxRate);

    out.push({ subtotal: subtotal, tax: tax });
    // integer cents: no float drift when summing many lines
    sumSubtotal += Math.round(subtotal * 100);
    sumTax += Math.round(tax * 100);
  });

  return {
    lines: out,
    subtotal: sumSubtotal / 100,
    tax: sumTax / 100,
    total: (sumSubtotal + sumTax) / 100,
  };
}

if (typeof module !== "undefined" && module.exports) {
  module.exports = { posRound2: posRound2, posLineSubtotal: posLineSubtotal, posLineTax: posLineTax, posOrderTotals: posOrderTotals };
}
