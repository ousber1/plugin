/* Calcul d'imposition hors du fil principal (l'interface reste fluide pendant l'optimisation). */
importScripts('../nesting/engine.js', 'impose.js');
self.onmessage = function (e) {
  var d = e.data;
  try {
    if (d.msg) { self.HocImpose.setMessages(d.msg); }
    self.postMessage({ ok: true, result: self.HocImpose.plan(d.P, d.items, d.fixed || []) });
  }
  catch (err) { self.postMessage({ ok: false, message: String(err && err.message || err) }); }
};
