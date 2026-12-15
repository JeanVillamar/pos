/*=============================================
POS money rules, mirrored from cms/controllers/pos.helper.php
(pos_cents_*, pos_calculate_order): every amount is computed in INTEGER
arithmetic (BigInt, so no overflow) and rounded half-up once per line; the order
totals are sums of those cents. No float rounding is involved, so the browser and
the server (any PHP version) always agree to the cent.
=============================================*/

function posFixed(value, scale) {
  // same float->integer step as PHP pos_fixed(): floor(|v| + 0.5), sign kept
  var v = Number(value) * scale;
  return BigInt(v < 0 ? -Math.floor(-v + 0.5) : Math.floor(v + 0.5));
}

function posDivHalfUp(numerator, denominator) {
  return (2n * numerator + denominator) / (2n * denominator);
}

// cents (BigInt) of a line after discount: price*qty*(100-discount%)
function posCentsSubtotal(price, qty, discountPercent) {
  var priceUnits = posFixed(price, 10000);
  var q = BigInt(Math.floor(Number(qty) + 0.5));
  var factor = 10000n - posFixed(discountPercent, 100);

  if (priceUnits <= 0n || q <= 0n || factor <= 0n) {
    return 0n;
  }

  return posDivHalfUp(priceUnits * q * factor, 1000000n);
}

function posCentsTax(subtotalCents, taxRate) {
  var rateBp = posFixed(taxRate, 100);

  return subtotalCents <= 0n || rateBp <= 0n ? 0n : posDivHalfUp(subtotalCents * rateBp, 10000n);
}

function posLineSubtotal(price, qty, discountPercent) {
  return Number(posCentsSubtotal(price, qty, discountPercent)) / 100;
}

function posLineTax(subtotal, taxRate) {
  return Number(posCentsTax(posFixed(subtotal, 100), taxRate)) / 100;
}

// lines: [{price, qty, discount (%), taxRate (%)}] -> {subtotal, tax, total, lines: [{subtotal, tax}]}
function posOrderTotals(lines) {
  var sumSubtotal = 0n;
  var sumTax = 0n;
  var out = [];

  lines.forEach(function (line) {
    var subtotal = posCentsSubtotal(line.price, line.qty, line.discount);
    var tax = posCentsTax(subtotal, line.taxRate);

    out.push({ subtotal: Number(subtotal) / 100, tax: Number(tax) / 100 });
    sumSubtotal += subtotal;
    sumTax += tax;
  });

  return {
    lines: out,
    subtotal: Number(sumSubtotal) / 100,
    tax: Number(sumTax) / 100,
    total: Number(sumSubtotal + sumTax) / 100,
  };
}

if (typeof module !== "undefined" && module.exports) {
  module.exports = { posLineSubtotal: posLineSubtotal, posLineTax: posLineTax, posOrderTotals: posOrderTotals };
}
