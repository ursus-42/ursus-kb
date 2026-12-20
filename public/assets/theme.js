/* ursus-kb – gewähltes Design (Hell/Dunkel) vor dem Zeichnen setzen, damit nichts aufblitzt.
   Ohne Wahl folgt die Seite der Einstellung des Geräts. Der Umschalter steht in app.js. */
(function () {
  var t = null;
  try { t = window.localStorage.getItem('kb-theme'); } catch (e) { /* Speicher gesperrt */ }
  if (t === 'light' || t === 'dark') { document.documentElement.setAttribute('data-theme', t); }
}());
