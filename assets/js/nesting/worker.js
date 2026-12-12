/* Web Worker de l'auto nesting : calcule l'imbrication sans bloquer l'interface. */
/* global HocNesting */
importScripts('engine.js');
onmessage = function (e) { postMessage(HocNesting.pack(e.data.items, e.data.opts)); };
