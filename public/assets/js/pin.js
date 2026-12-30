// PIN page: digits only.
(function () {
  var box = document.getElementById('pin');
  if (!box) return;
  box.addEventListener('input', function () { box.value = box.value.replace(/[^0-9]/g, '').slice(0, 4); });
})();
