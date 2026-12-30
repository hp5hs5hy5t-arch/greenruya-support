(function () {
  var lang = 'en';
  try { lang = localStorage.getItem('gr_lang') || ((navigator.language || '').slice(0, 2) === 'ar' ? 'ar' : 'en'); } catch (e) {}
  function apply(l) {
    document.documentElement.lang = l;
    document.documentElement.dir = l === 'ar' ? 'rtl' : 'ltr';
    try { localStorage.setItem('gr_lang', l); } catch (e) {}
  }
  apply(lang);
  document.getElementById('lang').addEventListener('click', function () {
    apply(document.documentElement.lang === 'ar' ? 'en' : 'ar');
  });
})();
