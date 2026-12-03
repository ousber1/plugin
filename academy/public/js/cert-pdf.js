/* Official certificate: live preview + real PDF file (A4, one page per certificate).
   Uses CertCore (templates), html-to-image (browser rendering → image) and jsPDF. */
(function () {
    'use strict';
    var C = window.CertCore;

    function tplOf(state) { return C.tplOf(state.template); }
    function size(state) { var o = state.kind === 'transcript' ? 'port' : tplOf(state).o; return o === 'land' ? { w: 1122, h: 793, mmW: 297, mmH: 210, o: 'landscape' } : { w: 793, h: 1122, mmW: 210, mmH: 297, o: 'portrait' }; }
    function html(state) {
        var out = state.kind === 'transcript' ? window.Transcript.render(state) : C.render(state);
        if (state.revoked) out = out.replace(/<\/div>$/, '<div class="cert__void">VOID — ملغاة</div></div>');
        return out;
    }

    /* Scaled preview inside a frame element. */
    function mount(frame, state) {
        frame.innerHTML = html(state);
        var page = frame.firstElementChild, sz = size(state);
        function fit() {
            var s = Math.min(1, frame.clientWidth / sz.w);
            page.style.transform = 'scale(' + s + ')';
            frame.style.height = Math.ceil(sz.h * s) + 'px';
        }
        fit();
        if (!frame.dataset.fit) { frame.dataset.fit = '1'; window.addEventListener('resize', function () { var p = frame.firstElementChild; if (p) mount(frame, frame._state); }); }
        frame._state = state;
        return page;
    }

    function waitImages(node) {
        var imgs = Array.prototype.slice.call(node.querySelectorAll('img'));
        return Promise.all(imgs.map(function (img) {
            if (img.complete && img.naturalWidth) return null;
            return new Promise(function (res) { img.onload = img.onerror = res; });
        }));
    }

    /* Build the PDF. states: array of renderer states. */
    function download(states, filename, onProgress) {
        if (!window.htmlToImage || !window.jspdf) return Promise.reject(new Error('libs'));
        var stage = document.createElement('div');
        stage.setAttribute('aria-hidden', 'true');
        stage.style.cssText = 'position:fixed;top:0;left:0;width:0;height:0;overflow:hidden;z-index:-1;pointer-events:none';
        document.body.appendChild(stage);
        var pdf = null;
        var ready = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
        var chain = ready;
        states.forEach(function (state, i) {
            chain = chain.then(function () {
                var sz = size(state);
                var holder = document.createElement('div');
                holder.style.cssText = 'position:absolute;top:0;left:0;width:' + sz.w + 'px;height:' + sz.h + 'px';
                holder.innerHTML = html(state);
                stage.appendChild(holder);
                var node = holder.firstElementChild;
                return waitImages(node).then(function () {
                    return window.htmlToImage.toJpeg(node, { quality: 0.93, pixelRatio: 2, width: sz.w, height: sz.h, cacheBust: false });
                }).then(function (img) {
                    if (!pdf) pdf = new window.jspdf.jsPDF({ orientation: sz.o, unit: 'mm', format: 'a4', compress: true });
                    else pdf.addPage('a4', sz.o);
                    pdf.addImage(img, 'JPEG', 0, 0, sz.mmW, sz.mmH, undefined, 'FAST');
                    stage.removeChild(holder);
                    if (onProgress) onProgress(i + 1, states.length);
                });
            });
        });
        return chain.then(function () {
            pdf.setProperties({ title: filename, creator: document.title });
            pdf.save(filename.replace(/[^\w\-]+/g, '_') + '.pdf');
        }).finally(function () { stage.remove(); });
    }

    /* Wire buttons: [data-cert-pdf] (download) and [data-cert-print]. */
    function bind(states, filename) {
        document.querySelectorAll('[data-cert-pdf]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var label = btn.innerHTML;
                btn.disabled = true;
                download(states, filename, function (n, total) { btn.textContent = '… ' + n + ' / ' + total; })
                    .catch(function () { alert(btn.getAttribute('data-error') || 'PDF error'); })
                    .finally(function () { btn.disabled = false; btn.innerHTML = label; });
            });
        });
        document.querySelectorAll('[data-cert-print]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var out = document.getElementById('cert-print');
                if (!out) { out = document.createElement('div'); out.id = 'cert-print'; out.className = 'cert-print'; document.body.appendChild(out); }
                out.innerHTML = states.map(html).join('');
                var o = size(states[0]).o;
                var st = document.getElementById('cert-page-style') || document.head.appendChild(Object.assign(document.createElement('style'), { id: 'cert-page-style' }));
                st.textContent = '@media print { @page { size: A4 ' + o + '; margin: 0; } }';
                document.body.classList.add('cert-printing');
                setTimeout(function () { window.print(); setTimeout(function () { document.body.classList.remove('cert-printing'); }, 1200); }, 80);
            });
        });
    }

    window.CertPdf = { mount: mount, download: download, bind: bind, size: size, html: html };
})();
