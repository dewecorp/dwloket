/**
 * DW Loket - Aksi struk untuk mobile
 * - Cetak struk ke printer thermal Bluetooth (Web Bluetooth / ESC-POS)
 * - Bagikan struk ke sosial media
 * - Simpan / bagikan struk sebagai gambar
 *
 * Data struk diisi lewat window.STRUK_ACTIONS (lihat libs/struk_actions.php).
 */
(function () {
    'use strict';

    var cfg = window.STRUK_ACTIONS || {};
    var width = parseInt(cfg.width, 10) || 32;
    var busy = false;

    var BT_SERVICES = [
        0xFFE0, 0xFFE1, 0xFF00, 0xFFF0, 0xFFB0, 0x18F0, 0x18F1, 0xAE30, 0xFE00,
        '0000ffe0-0000-1000-8000-00805f9b34fb',
        '0000ffe1-0000-1000-8000-00805f9b34fb',
        '0000ff00-0000-1000-8000-00805f9b34fb',
        '000018f0-0000-1000-8000-00805f9b34fb',
        '000018f1-0000-1000-8000-00805f9b34fb',
        '0000ae30-0000-1000-8000-00805f9b34fb',
        '49535343-fe7d-4ae5-8fa9-9fafd205e455',
        'e7810a71-73ae-499d-8c15-faa9aef0c3f2'
    ];

    var ICONS = {
        bluetooth: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.5 6.5l11 11L12 23V1l5.5 5.5-11 11"/></svg>',
        share: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>',
        social: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>',
        print: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>'
    };

    function el(id) {
        return document.getElementById(id);
    }

    function qsa(selector) {
        return Array.prototype.slice.call(document.querySelectorAll(selector));
    }

    function repeat(text, count) {
        var result = '';
        for (var i = 0; i < count; i++) result += text;
        return result;
    }

    function delay(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function setStatus(message, level) {
        qsa('[data-struk-status]').forEach(function (node) {
            node.textContent = message || '';
            node.setAttribute('data-level', level || '');
        });
    }

    function toast(message, level) {
        var node = document.createElement('div');
        node.className = 'struk-toast' + (level ? ' struk-toast-' + level : '');
        node.textContent = message;
        document.body.appendChild(node);
        setTimeout(function () {
            if (node.parentNode) node.parentNode.removeChild(node);
        }, 3500);
    }

    function injectStyles() {
        if (el('strukActionsStyles')) return;
        var css = [
            '.struk-toolbar,.struk-toolbar *,.struk-share-modal,.struk-share-modal *,.struk-toast{box-sizing:border-box!important;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif!important;}',
            '.struk-toolbar{position:fixed!important;left:50%!important;bottom:12px!important;bottom:calc(12px + env(safe-area-inset-bottom,0px))!important;transform:translateX(-50%)!important;z-index:99999!important;width:calc(100% - 20px)!important;max-width:560px!important;margin:0!important;padding:10px!important;background:#ffffff!important;color:#111827!important;border:1px solid #e5e7eb!important;border-radius:16px!important;box-shadow:0 12px 30px rgba(0,0,0,.18)!important;font-size:13px!important;line-height:1.3!important;}',
            '.struk-toolbar-head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:8px!important;margin-bottom:8px!important;}',
            '.struk-toolbar-title{font-size:13px!important;font-weight:700!important;color:#111827!important;white-space:nowrap!important;}',
            '.struk-width-wrap{display:flex!important;align-items:center!important;gap:5px!important;font-size:11px!important;color:#6b7280!important;white-space:nowrap!important;}',
            '#strukWidth{height:28px!important;padding:0 4px!important;border:1px solid #d1d5db!important;border-radius:8px!important;background:#ffffff!important;color:#111827!important;font-size:11px!important;}',
            '.struk-toolbar-actions{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr))!important;gap:6px!important;}',
            '.struk-btn{display:flex!important;flex-direction:column!important;align-items:center!important;justify-content:center!important;gap:3px!important;min-height:54px!important;padding:6px 3px!important;border:0!important;border-radius:11px!important;color:#ffffff!important;font-size:10px!important;font-weight:700!important;line-height:1.1!important;cursor:pointer!important;-webkit-tap-highlight-color:transparent!important;}',
            '.struk-btn *{color:#ffffff!important;}',
            '.struk-btn:active{transform:scale(.97)!important;}',
            '.struk-btn[disabled]{opacity:.55!important;cursor:wait!important;}',
            '.struk-btn--bluetooth{background:#0d6efd!important;}',
            '.struk-btn--share{background:#198754!important;}',
            '.struk-btn--social{background:#6f42c1!important;}',
            '.struk-btn--print{background:#343a40!important;}',
            '.struk-status{margin-top:7px!important;min-height:14px!important;font-size:11px!important;line-height:1.3!important;color:#6b7280!important;text-align:center!important;word-break:break-word!important;}',
            '[data-struk-status][data-level="success"]{color:#198754!important;}',
            '[data-struk-status][data-level="error"]{color:#dc3545!important;}',
            '[data-struk-status][data-level="info"]{color:#0d6efd!important;}',
            '.struk-share-modal{position:fixed!important;top:0!important;right:0!important;bottom:0!important;left:0!important;inset:0!important;z-index:100000!important;display:none!important;align-items:flex-end!important;justify-content:center!important;padding:12px!important;background:rgba(17,24,39,.55)!important;}',
            '.struk-share-modal.is-open{display:flex!important;}',
            '.struk-share-dialog{width:100%!important;max-width:430px!important;padding:18px!important;background:#ffffff!important;color:#111827!important;border-radius:18px!important;box-shadow:0 20px 50px rgba(0,0,0,.28)!important;}',
            '.struk-share-head{display:flex!important;align-items:center!important;justify-content:space-between!important;gap:10px!important;margin-bottom:14px!important;}',
            '.struk-share-head h3{margin:0!important;font-size:16px!important;font-weight:800!important;color:#111827!important;}',
            '.struk-share-close{width:32px!important;height:32px!important;border:0!important;border-radius:50%!important;background:#f3f4f6!important;color:#111827!important;font-size:20px!important;line-height:1!important;cursor:pointer!important;}',
            '.struk-share-grid{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important;}',
            '.struk-social-link,.struk-social-btn{display:flex!important;align-items:center!important;justify-content:center!important;gap:7px!important;min-height:42px!important;padding:8px 10px!important;border:1px solid #e5e7eb!important;border-radius:11px!important;background:#f9fafb!important;color:#111827!important;font-size:12px!important;font-weight:700!important;text-decoration:none!important;cursor:pointer!important;}',
            '.struk-social-link:active,.struk-social-btn:active{transform:scale(.98)!important;}',
            '.struk-social-link--wa{background:#e8f8ef!important;border-color:#b7ebc9!important;color:#0f7a3d!important;}',
            '.struk-social-link--tg{background:#e8f4ff!important;border-color:#b9dcff!important;color:#1364a3!important;}',
            '.struk-social-link--fb{background:#e9edff!important;border-color:#c3ccff!important;color:#3048b8!important;}',
            '.struk-social-link--x{background:#f2f2f2!important;border-color:#d8d8d8!important;color:#111827!important;}',
            '.struk-social-btn--image{background:#fff5e6!important;border-color:#ffd8a1!important;color:#9a5b00!important;}',
            '.struk-share-note{margin:12px 0 0!important;font-size:11px!important;line-height:1.4!important;color:#6b7280!important;}',
            '.struk-toast{position:fixed!important;left:50%!important;top:16px!important;transform:translateX(-50%)!important;z-index:100001!important;max-width:calc(100% - 28px)!important;padding:10px 14px!important;border-radius:10px!important;background:#111827!important;color:#ffffff!important;font-size:12px!important;font-weight:600!important;line-height:1.35!important;box-shadow:0 10px 25px rgba(0,0,0,.25)!important;}',
            '.struk-toast-success{background:#198754!important;}',
            '.struk-toast-error{background:#dc3545!important;}',
            '@media (min-width:769px){.struk-toolbar{position:static!important;transform:none!important;margin:14px auto 0!important;max-width:460px!important;}}',
            '@media (max-width:768px){body.struk-has-toolbar{padding-bottom:150px!important;}}',
            '@media print{.struk-toolbar,.struk-share-modal,.struk-toast{display:none!important;}body.struk-has-toolbar{padding-bottom:0!important;}}'
        ].join('');
        var style = document.createElement('style');
        style.id = 'strukActionsStyles';
        style.textContent = css;
        document.head.appendChild(style);
    }

    function toolbarHtml() {
        var selected32 = width === 32 ? ' selected' : '';
        var selected48 = width === 48 ? ' selected' : '';
        return '' +
            '<div class="struk-toolbar" id="strukToolbar">' +
                '<div class="struk-toolbar-head">' +
                    '<span class="struk-toolbar-title">Cetak &amp; Bagikan Struk</span>' +
                    '<label class="struk-width-wrap">Lebar' +
                        '<select id="strukWidth" aria-label="Lebar kertas struk">' +
                            '<option value="32"' + selected32 + '>58 mm</option>' +
                            '<option value="48"' + selected48 + '>80 mm</option>' +
                        '</select>' +
                    '</label>' +
                '</div>' +
                '<div class="struk-toolbar-actions">' +
                    '<button type="button" class="struk-btn struk-btn--bluetooth" data-struk-action="bluetooth">' + ICONS.bluetooth + '<span>Bluetooth</span></button>' +
                    '<button type="button" class="struk-btn struk-btn--share" data-struk-action="share">' + ICONS.share + '<span>Bagikan</span></button>' +
                    '<button type="button" class="struk-btn struk-btn--social" data-struk-action="social">' + ICONS.social + '<span>Sosmed</span></button>' +
                    '<button type="button" class="struk-btn struk-btn--print" data-struk-action="print">' + ICONS.print + '<span>Cetak</span></button>' +
                '</div>' +
                '<div class="struk-status" data-struk-status>Pilih aksi struk di atas.</div>' +
            '</div>';
    }

    function shareModalHtml() {
        return '' +
            '<div class="struk-share-modal" id="strukShareModal" role="dialog" aria-modal="true" aria-labelledby="strukShareTitle">' +
                '<div class="struk-share-dialog">' +
                    '<div class="struk-share-head">' +
                        '<h3 id="strukShareTitle">Bagikan Struk</h3>' +
                        '<button type="button" class="struk-share-close" data-struk-close aria-label="Tutup">&times;</button>' +
                    '</div>' +
                    '<div class="struk-share-grid">' +
                        '<a class="struk-social-link struk-social-link--wa" data-share-link="whatsapp" target="_blank" rel="noopener noreferrer">WhatsApp</a>' +
                        '<a class="struk-social-link struk-social-link--tg" data-share-link="telegram" target="_blank" rel="noopener noreferrer">Telegram</a>' +
                        '<a class="struk-social-link struk-social-link--fb" data-share-link="facebook" target="_blank" rel="noopener noreferrer">Facebook</a>' +
                        '<a class="struk-social-link struk-social-link--x" data-share-link="x" target="_blank" rel="noopener noreferrer">X / Twitter</a>' +
                        '<button type="button" class="struk-social-btn" data-struk-action="copy">Salin Teks</button>' +
                        '<button type="button" class="struk-social-btn struk-social-btn--image" data-struk-action="image">Bagikan Gambar</button>' +
                    '</div>' +
                    '<p class="struk-share-note">Untuk printer thermal Bluetooth: nyalakan printer, aktifkan Bluetooth HP, lalu tekan tombol Bluetooth. Printer harus mendukung BLE (Web Bluetooth).</p>' +
                '</div>' +
            '</div>';
    }

    function wrapWords(value, max) {
        var text = String(value == null ? '' : value).replace(/\s+/g, ' ').trim();
        if (!text) return [''];
        var words = text.split(' ');
        var lines = [];
        var current = '';
        words.forEach(function (word) {
            while (word.length > max) {
                if (current) {
                    lines.push(current);
                    current = '';
                }
                lines.push(word.slice(0, max));
                word = word.slice(max);
            }
            if (!current) {
                current = word;
            } else if ((current + ' ' + word).length <= max) {
                current += ' ' + word;
            } else {
                lines.push(current);
                current = word;
            }
        });
        if (current || !lines.length) lines.push(current);
        return lines;
    }

    function center(text) {
        var value = String(text == null ? '' : text);
        if (value.length >= width) return value.slice(0, width);
        var left = Math.floor((width - value.length) / 2);
        return repeat(' ', left) + value;
    }

    function rowLines(label, value) {
        var prefix = label + ' : ';
        var max = width - prefix.length;
        var lines = wrapWords(value, max > 4 ? max : width);
        return lines.map(function (line, index) {
            return (index === 0 ? prefix : repeat(' ', prefix.length)) + line;
        });
    }

    function buildReceiptText() {
        var lines = [];
        lines.push(center('DW LOKET'));
        lines.push(center('STRUK TRANSAKSI'));
        lines.push(repeat('=', width));
        lines = lines.concat(rowLines('ID Transaksi', cfg.id || '-'));
        lines = lines.concat(rowLines('ID Pelanggan', cfg.idpel || '-'));
        lines = lines.concat(rowLines('Tanggal', cfg.tanggal || '-'));
        lines = lines.concat(rowLines('Nama', cfg.nama || '-'));
        lines = lines.concat(rowLines('Produk', cfg.produk || '-'));
        if (cfg.ket) lines = lines.concat(rowLines(cfg.ketLabel || 'Keterangan', cfg.ket));
        lines.push(repeat('-', width));
        lines = lines.concat(rowLines('TOTAL BAYAR', cfg.harga || 'Rp 0'));
        lines.push(repeat('-', width));
        (cfg.footer || []).forEach(function (footer) {
            wrapWords(footer, width).forEach(function (line) {
                lines.push(center(line));
            });
        });
        return lines.join('\n');
    }

    function stripAccents(text) {
        var value = String(text == null ? '' : text);
        if (value.normalize) {
            value = value.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }
        return value;
    }

    function buildEscPos(text) {
        var ascii = stripAccents(text).replace(/\r\n/g, '\n');
        var bytes = [0x1B, 0x40, 0x1B, 0x61, 0x00, 0x1B, 0x21, 0x00];
        for (var i = 0; i < ascii.length; i++) {
            var code = ascii.charCodeAt(i);
            if (code === 10) {
                bytes.push(0x0A);
            } else if (code >= 32 && code <= 126) {
                bytes.push(code);
            } else {
                bytes.push(0x3F);
            }
        }
        bytes.push(0x0A, 0x0A, 0x0A, 0x1D, 0x56, 0x42, 0x00);
        return new Uint8Array(bytes);
    }

    async function findWriteCharacteristic(server) {
        var services = await server.getPrimaryServices();
        var fallback = null;
        for (var i = 0; i < services.length; i++) {
            var characteristics = await services[i].getCharacteristics();
            for (var j = 0; j < characteristics.length; j++) {
                var props = characteristics[j].properties || {};
                if (props.writeWithoutResponse || props.write) {
                    if (props.writeWithoutResponse) return characteristics[j];
                    if (!fallback) fallback = characteristics[j];
                }
            }
        }
        return fallback;
    }

    async function writeChunks(characteristic, data) {
        var chunkSize = 120;
        for (var offset = 0; offset < data.length; offset += chunkSize) {
            var chunk = data.slice(offset, offset + chunkSize);
            if (characteristic.properties.writeWithoutResponse && characteristic.writeValueWithoutResponse) {
                await characteristic.writeValueWithoutResponse(chunk);
            } else if (characteristic.writeValueWithResponse) {
                await characteristic.writeValueWithResponse(chunk);
            } else {
                await characteristic.writeValue(chunk);
            }
            await delay(30);
        }
    }

    async function printBluetooth() {
        if (busy) return;
        if (!navigator.bluetooth) {
            toast('Browser tidak mendukung Web Bluetooth. Gunakan Chrome di Android.', 'error');
            setStatus('Web Bluetooth tidak tersedia di browser ini. Gunakan Chrome Android.', 'error');
            return;
        }
        if (!window.isSecureContext) {
            toast('Bluetooth butuh HTTPS atau localhost.', 'error');
            setStatus('Bluetooth hanya bisa dipakai lewat HTTPS atau localhost.', 'error');
            return;
        }

        busy = true;
        var buttons = qsa('[data-struk-action="bluetooth"]');
        buttons.forEach(function (button) { button.disabled = true; });
        setStatus('Mencari printer Bluetooth...', 'info');

        try {
            var device = await navigator.bluetooth.requestDevice({
                acceptAllDevices: true,
                optionalServices: BT_SERVICES
            });
            var deviceName = device.name || 'Printer Bluetooth';
            setStatus('Menghubungkan ke ' + deviceName + '...', 'info');

            var server = await device.gatt.connect();
            var characteristic = await findWriteCharacteristic(server);
            if (!characteristic) {
                throw new Error('Printer tidak punya karakteristik tulis ESC/POS yang dikenali.');
            }

            setStatus('Mengirim struk ke ' + deviceName + '...', 'info');
            await writeChunks(characteristic, buildEscPos(buildReceiptText()));
            setStatus('Struk berhasil dikirim ke ' + deviceName + '.', 'success');
            toast('Struk terkirim ke ' + deviceName, 'success');

            await delay(400);
            try {
                if (device.gatt.connected) device.gatt.disconnect();
            } catch (disconnectError) {
                /* abaikan */
            }
        } catch (error) {
            if (error && (error.name === 'NotFoundError' || error.name === 'AbortError')) {
                setStatus('Pemilihan printer dibatalkan.', '');
            } else {
                var message = error && error.message ? error.message : 'Gagal mencetak lewat Bluetooth.';
                setStatus(message, 'error');
                toast(message, 'error');
            }
        } finally {
            busy = false;
            buttons.forEach(function (button) { button.disabled = false; });
        }
    }

    function shareText() {
        return 'Struk Transaksi DW LOKET\n\n' + buildReceiptText();
    }

    function shareTitle() {
        return 'Struk Transaksi #' + (cfg.id || '') + ' - DW LOKET';
    }

    function shareUrl() {
        return cfg.shareUrl || window.location.href.split('#')[0];
    }

    async function copyText(text) {
        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(text);
                return true;
            }
        } catch (error) {
            /* pakai fallback */
        }

        var textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', 'readonly');
        textarea.style.position = 'fixed';
        textarea.style.top = '0';
        textarea.style.left = '0';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.focus();
        textarea.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (error) {
            ok = false;
        }
        document.body.removeChild(textarea);
        return ok;
    }

    async function shareReceipt() {
        var text = shareText();
        if (navigator.share) {
            try {
                await navigator.share({ title: shareTitle(), text: text });
                setStatus('Struk berhasil dibagikan.', 'success');
                return;
            } catch (error) {
                if (error && error.name === 'AbortError') {
                    setStatus('Berbagi struk dibatalkan.', '');
                    return;
                }
            }
        }
        openSocialModal();
    }

    function openSocialModal() {
        var modal = el('strukShareModal');
        if (!modal) return;

        var text = shareText();
        var title = shareTitle();
        var url = shareUrl();
        var encodedText = encodeURIComponent(title + '\n\n' + text);
        var encodedUrl = encodeURIComponent(url);
        var links = {
            whatsapp: 'https://wa.me/?text=' + encodedText,
            telegram: 'https://t.me/share/url?url=' + encodedUrl + '&text=' + encodedText,
            facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + encodedUrl,
            x: 'https://twitter.com/intent/tweet?text=' + encodedText + '&url=' + encodedUrl
        };

        Object.keys(links).forEach(function (key) {
            var link = modal.querySelector('[data-share-link="' + key + '"]');
            if (link) link.href = links[key];
        });

        modal.classList.add('is-open');
        setStatus('Pilih aplikasi untuk membagikan struk.', '');
    }

    function closeSocialModal() {
        var modal = el('strukShareModal');
        if (modal) modal.classList.remove('is-open');
    }

    function canvasToFile(canvas) {
        return new Promise(function (resolve, reject) {
            canvas.toBlob(function (blob) {
                if (!blob) {
                    reject(new Error('Gagal membuat gambar struk.'));
                    return;
                }
                resolve(new File([blob], 'struk-' + (cfg.id || 'transaksi') + '.png', { type: 'image/png' }));
            }, 'image/png');
        });
    }

    async function buildImageFile() {
        var text = buildReceiptText();
        var lines = text.split('\n');
        var scale = 2;
        var fontSize = 18 * scale;
        var lineHeight = Math.round(fontSize * 1.35);
        var padding = 40;
        var font = '600 ' + fontSize + 'px "Courier New", Courier, monospace';

        var canvas = document.createElement('canvas');
        var context = canvas.getContext('2d');
        context.font = font;

        var maxWidth = 0;
        lines.forEach(function (line) {
            maxWidth = Math.max(maxWidth, context.measureText(line).width);
        });

        canvas.width = Math.max(640, Math.ceil(maxWidth + padding * 2));
        canvas.height = Math.ceil(lines.length * lineHeight + padding * 2);

        context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.fillStyle = '#111111';
        context.font = font;
        context.textBaseline = 'top';

        lines.forEach(function (line, index) {
            context.fillText(line, padding, padding + index * lineHeight);
        });

        return canvasToFile(canvas);
    }

    function downloadFile(file) {
        var url = URL.createObjectURL(file);
        var link = document.createElement('a');
        link.href = url;
        link.download = file.name || 'struk.png';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    }

    async function shareImage() {
        setStatus('Membuat gambar struk...', 'info');
        try {
            var file = await buildImageFile();
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                try {
                    await navigator.share({
                        files: [file],
                        title: shareTitle(),
                        text: 'Struk Transaksi DW LOKET'
                    });
                    setStatus('Gambar struk berhasil dibagikan.', 'success');
                    closeSocialModal();
                    return;
                } catch (error) {
                    if (error && error.name === 'AbortError') {
                        setStatus('Berbagi gambar struk dibatalkan.', '');
                        return;
                    }
                }
            }
            downloadFile(file);
            setStatus('Gambar struk disimpan ke perangkat.', 'success');
            toast('Gambar struk disimpan.', 'success');
            closeSocialModal();
        } catch (error) {
            var message = error && error.message ? error.message : 'Gagal membuat gambar struk.';
            setStatus(message, 'error');
            toast(message, 'error');
        }
    }

    async function copyReceipt() {
        var ok = await copyText(shareText());
        if (ok) {
            setStatus('Teks struk disalin.', 'success');
            toast('Teks struk disalin.', 'success');
            closeSocialModal();
        } else {
            setStatus('Gagal menyalin teks struk.', 'error');
        }
    }

    function printReceipt() {
        if (cfg.printUrl) {
            window.open(cfg.printUrl, '_blank');
        } else {
            window.print();
        }
    }

    function handleAction(action) {
        if (action === 'bluetooth') return printBluetooth();
        if (action === 'share') return shareReceipt();
        if (action === 'social') return openSocialModal();
        if (action === 'image') return shareImage();
        if (action === 'copy') return copyReceipt();
        if (action === 'print') return printReceipt();
        return null;
    }

    function bindEvents() {
        document.addEventListener('click', function (event) {
            var actionNode = event.target.closest ? event.target.closest('[data-struk-action]') : null;
            if (actionNode) {
                event.preventDefault();
                handleAction(actionNode.getAttribute('data-struk-action'));
                return;
            }

            var closeNode = event.target.closest ? event.target.closest('[data-struk-close]') : null;
            if (closeNode) {
                event.preventDefault();
                closeSocialModal();
                return;
            }

            var modal = el('strukShareModal');
            if (modal && event.target === modal) closeSocialModal();
        });

        document.addEventListener('change', function (event) {
            if (event.target && event.target.id === 'strukWidth') {
                var selected = parseInt(event.target.value, 10);
                if (selected === 32 || selected === 48) {
                    width = selected;
                    setStatus('Lebar struk diubah ke ' + (selected === 32 ? '58 mm' : '80 mm') + '.', '');
                }
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') closeSocialModal();
        });
    }

    function init() {
        injectStyles();

        if (cfg.toolbar !== false) {
            if (!el('strukToolbar')) {
                document.body.insertAdjacentHTML('beforeend', toolbarHtml());
                document.body.classList.add('struk-has-toolbar');
            }
        }

        if (!el('strukShareModal')) {
            document.body.insertAdjacentHTML('beforeend', shareModalHtml());
        }

        bindEvents();
    }

    window.StrukActions = {
        printBluetooth: printBluetooth,
        share: shareReceipt,
        social: openSocialModal,
        image: shareImage,
        print: printReceipt,
        buildText: buildReceiptText
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
