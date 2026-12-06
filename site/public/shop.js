"use strict";
const checkout = document.querySelector("#checkout-form");
if (checkout) {
  const addressField = document.querySelector("#address-field");
  const addressInput = addressField.querySelector("input");
  const feeLabel = document.querySelector("#fee-out");
  const totalLabel = document.querySelector("#total-out");
  const discountLine = document.querySelector("#discount-line");
  const promoInput = checkout.elements.promo_code;
  const format = value => value.toLocaleString("ru-RU") + " ₽";
  function updateSummary() {
    const courier = checkout.elements.delivery.value === "courier";
    const fee = courier ? Number(totalLabel.dataset.courier) : 0;
    const promoApplies = promoInput.value === discountLine.dataset.promo;
    const discount = promoApplies ? Number(discountLine.dataset.discount) : 0;
    addressField.hidden = !courier;
    addressInput.required = courier;
    feeLabel.textContent = courier ? format(fee) : "Бесплатно";
    discountLine.hidden = !promoApplies;
    totalLabel.textContent = format(Number(totalLabel.dataset.subtotal) - discount + fee);
  }
  checkout.querySelectorAll('[name="delivery"]').forEach(radio => radio.addEventListener("change", updateSummary));
  promoInput.addEventListener("input", updateSummary);
  updateSummary();
}

