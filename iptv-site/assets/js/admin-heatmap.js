/* Click heatmap: renders the page in a same-origin iframe and paints recorded clicks on a canvas. */
(function () {
  'use strict';
  var box = document.querySelector('[data-heatmap]');
  if (!box) return;
  var pts = []; try { pts = JSON.parse(document.querySelector('[data-heatmap-points]').textContent || '[]'); } catch (e) {}
  var W = +box.dataset.w, stage = box.querySelector('.hm-stage'), frame = stage.querySelector('iframe'), cv = stage.querySelector('canvas');
  stage.style.width = W + 'px'; frame.style.width = W + 'px';
  function fit(H) {
    var k = Math.min(1, box.clientWidth / W);
    stage.style.transform = 'scale(' + k + ')'; box.style.height = Math.ceil(H * k) + 'px';
  }
  function palette() {
    var c = document.createElement('canvas'); c.width = 256; c.height = 1; var g = c.getContext('2d'), gr = g.createLinearGradient(0, 0, 256, 0);
    gr.addColorStop(0.15, '#2563eb'); gr.addColorStop(0.45, '#22c55e'); gr.addColorStop(0.7, '#facc15'); gr.addColorStop(1, '#dc2626');
    g.fillStyle = gr; g.fillRect(0, 0, 256, 1); return g.getImageData(0, 0, 256, 1).data;
  }
  function draw(H) {
    cv.width = W; cv.height = H; cv.style.width = W + 'px'; cv.style.height = H + 'px';
    var g = cv.getContext('2d'), r = W < 500 ? 18 : 26;
    g.clearRect(0, 0, W, H);
    pts.forEach(function (p) {
      var x = p[0] / 1000 * W, y = p[1], gr = g.createRadialGradient(x, y, 0, x, y, r);
      gr.addColorStop(0, 'rgba(0,0,0,0.35)'); gr.addColorStop(1, 'rgba(0,0,0,0)');
      g.fillStyle = gr; g.fillRect(x - r, y - r, r * 2, r * 2);
    });
    if (!pts.length) return;
    var img = g.getImageData(0, 0, W, H), d = img.data, pal = palette();
    for (var i = 0; i < d.length; i += 4) {
      var a = d[i + 3]; if (!a) continue;
      var o = Math.min(255, a * 2) * 4;
      d[i] = pal[o]; d[i + 1] = pal[o + 1]; d[i + 2] = pal[o + 2]; d[i + 3] = Math.min(220, 60 + a * 1.6);
    }
    g.putImageData(img, 0, 0);
  }
  frame.addEventListener('load', function () {
    var H = 2000;
    try { var doc = frame.contentDocument; H = Math.min(8000, Math.max(doc.documentElement.scrollHeight, doc.body ? doc.body.scrollHeight : 0)); } catch (e) {}
    frame.style.height = H + 'px'; draw(H); fit(H);
  });
  addEventListener('resize', function () { fit(parseInt(frame.style.height, 10) || 2000); });
  frame.src = box.dataset.src;
})();
