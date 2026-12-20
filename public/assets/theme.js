/* ursus-kb – gewähltes Design vor dem Zeichnen setzen, damit nichts aufblitzt.
   Standard ist hell; «Dunkel» nur, wenn es im Umschalter gewählt wurde (app.js). */
(function () {
  var t = null;
  try { t = window.localStorage.getItem('kb-theme'); } catch (e) { /* Speicher gesperrt */ }
  if (t === 'dark') { document.documentElement.setAttribute('data-theme', 'dark'); }
}());
