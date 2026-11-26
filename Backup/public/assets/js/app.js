/* ==========================
FORM VALIDATION
========================== */
document.addEventListener("DOMContentLoaded", () => {
const forms = document.querySelectorAll("form");
forms.forEach(form => {
form.addEventListener("submit", (e) => {
const requiredFields =
form.querySelectorAll("[required]");
let valid = true;
requiredFields.forEach(field => {
if (field.value.trim() === "") {
valid = false;
field.style.border =
"2px solid red";
}
else {
field.style.border =
"1px solid #ccc";
}
});
if (!valid) {
e.preventDefault();
alert(
"Please fill all required fields."
);
}
});
});
});
/* ==========================
PRODUCT LIVE SEARCH
========================== */
const searchBox =
document.getElementById("search");
if (searchBox) {
searchBox.addEventListener(
"keyup",
function () {
let keyword =
this.value;
fetch(
"../../api/products.php?keyword="
+ keyword
)
.then(response =>
response.json()
)
.then(data => {
let html = "";
data.forEach(product => {
html += `
<div class="product-box">
<h4>${product.name}</h4>
<p>
Category:
${product.category}
</p>
<p>
Price:
RWF ${product.price}
</p>
<p>
Stock:
${product.stock}
</p>
</div>
`;
});
const result =
document.getElementById(
"search-results"
);
if(result){
result.innerHTML =
html;
}
});
}
);
}
/* ==========================
SHOPPING CART
========================== */
let cartTotal = 0;
function addToCart(price)
{
cartTotal += Number(price);
let totalBox =
document.getElementById(
"cart-total"
);
if(totalBox){
totalBox.innerHTML =
cartTotal.toFixed(2);
}
alert(
"Product Added To Cart"
);
}
function removeFromCart(price)
{
cartTotal -= Number(price);
if(cartTotal < 0)
{
cartTotal = 0;
}
let totalBox =
document.getElementById(
"cart-total"
);
if(totalBox){
totalBox.innerHTML =
cartTotal.toFixed(2);
}
}
/* ==========================
ORDER CONFIRMATION
========================== */
function confirmOrder()
{
return confirm(
"Do you want to place this order?"
);
}
/* ==========================
DELETE CONFIRMATION
========================== */
function confirmDelete()
{
return confirm(
"Are you sure you want to delete this record?"
);
}
/* ==========================
PASSWORD CHECK
========================== */
function checkPassword()
{
let password =
document.getElementById(
"password"
);
let confirmPassword =
document.getElementById(
"confirm_password"
);
if(
password &&
confirmPassword
){
if(
password.value !==
confirmPassword.value
){
alert(
"Passwords do not match"
);
return false;
}
}
return true;
}
/* ==========================
INVOICE PRINTING
========================== */
function printInvoice()
{
window.print();
}
/* ==========================
SUCCESS MESSAGE
========================== */
function showSuccess(message)
{
alert(message);
}
/* ==========================
ERROR MESSAGE
========================== */
function showError(message)
{
alert(message);
}