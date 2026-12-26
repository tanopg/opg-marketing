/*
 * bộ xem media dùng chung toàn cổng (ảnh / video / audio / file) — lớp phủ toàn màn hình, không đụng bố cục trang.
 * Dùng: gắn lên phần tử  data-media="<nhóm>" data-src="<url>" [data-type="image|video|audio|file"] [data-name] [data-meta]
 *       bấm vào → mở bộ xem với mọi phần tử cùng nhóm (← → chuyển, Esc đóng, + − phóng to, R xoay).
 * audio có trình nghe riêng — sóng âm (giải mã bằng Web Audio, lỗi CORS thì về thanh tiến trình), play/pause,
 *       tua, âm lượng, tốc độ; phím Space phát/dừng, J/L lùi/tới 5 giây, M tắt tiếng. Chuyển / đóng là dừng phát.
 * Hoặc gọi:  MediaViewer.open([{src, type, name, meta}], index)
 */
(() => {
    if (window.MediaViewer) return;
    const IMG = /\.(jpe?g|png|webp|gif|avif|svg|jfif|heic)(\?|#|$)/i, VID = /\.(mp4|mov|webm|m4v)(\?|#|$)/i, AUD = /\.(mp3|wav|m4a|aac|ogg)(\?|#|$)/i;
    const guess = (u) => (IMG.test(u) ? 'image' : VID.test(u) ? 'video' : AUD.test(u) ? 'audio' : 'file');
    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const css = `
.mv{position:fixed;inset:0;z-index:9999;background:rgba(10,10,12,.94);color:#fff;display:grid;grid-template-rows:auto 1fr auto;font:13px/1.4 system-ui,sans-serif}
.mv-top{display:flex;align-items:center;gap:8px;padding:10px 14px;border-bottom:1px solid rgba(255,255,255,.08)}
.mv-name{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-weight:600}
.mv-btn{height:32px;min-width:32px;padding:0 10px;border-radius:8px;background:rgba(255,255,255,.08);color:#fff;border:0;cursor:pointer;display:inline-flex;align-items:center;gap:6px;white-space:nowrap}
.mv-btn:hover{background:rgba(255,255,255,.18)} .mv-btn.on{background:#fff;color:#111}
.mv-stage{position:relative;overflow:hidden;display:grid;place-items:center;min-height:0}
.mv-stage img{max-width:92%;max-height:92%;transition:transform .15s;cursor:grab;user-select:none}
.mv-stage video{max-width:92%;max-height:92%;border-radius:8px;background:#000}
.mv-au{width:min(620px,92vw);display:grid;gap:14px;padding:22px 24px 18px;border-radius:18px;background:linear-gradient(160deg,rgba(139,92,246,.16),rgba(255,255,255,.04) 55%);border:1px solid rgba(255,255,255,.1);box-shadow:0 24px 60px rgba(0,0,0,.45)}
.mv-au-head{display:flex;align-items:center;gap:12px;min-width:0}
.mv-au-ico{flex:0 0 44px;height:44px;border-radius:12px;display:grid;place-items:center;background:rgba(139,92,246,.28);color:#ddd6fe}
.mv-au-ico.on{animation:mvpulse 1.6s ease-in-out infinite}
@keyframes mvpulse{50%{box-shadow:0 0 0 6px rgba(139,92,246,.18)}}
.mv-au-title{font-size:15px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.mv-au-sub{font-size:12px;opacity:.6;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.mv-au-wave{position:relative;height:84px;cursor:pointer;touch-action:none}
.mv-au-wave canvas{width:100%;height:100%;display:block}
.mv-au-note{position:absolute;inset:auto 0 0;text-align:center;font-size:11px;opacity:.5;pointer-events:none}
.mv-au-time{display:flex;justify-content:space-between;font-size:12px;opacity:.75;font-variant-numeric:tabular-nums;margin-top:-6px}
.mv-au-ctrl{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.mv-au-play{width:56px;height:56px;border-radius:50%;border:0;background:#fff;color:#111;display:grid;place-items:center;cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.35);transition:transform .1s}
.mv-au-play:hover{transform:scale(1.05)} .mv-au-play:active{transform:scale(.97)}
.mv-au-skip{height:36px;min-width:36px;border-radius:50%;padding:0 8px;font-size:11px;font-weight:600}
.mv-au-grow{flex:1}
.mv-au-vol{display:flex;align-items:center;gap:6px}
.mv-au-vol input{width:90px;accent-color:#a78bfa;cursor:pointer}
.mv-au-rates{display:flex;gap:2px;padding:2px;border-radius:9px;background:rgba(255,255,255,.06)}
.mv-au-rates .mv-btn{height:28px;min-width:0;padding:0 7px;font-size:12px;background:none;font-variant-numeric:tabular-nums}
.mv-au-rates .mv-btn.on{background:#fff;color:#111}
.mv-au audio{display:none}
.mv-file{display:grid;gap:10px;justify-items:center;font-size:15px}
.mv-nav{position:absolute;top:50%;transform:translateY(-50%);width:44px;height:64px;border-radius:12px;background:rgba(255,255,255,.08);color:#fff;border:0;font-size:26px;cursor:pointer}
.mv-nav:hover{background:rgba(255,255,255,.2)} .mv-prev{left:14px} .mv-next{right:14px}
.mv-info{position:absolute;top:12px;right:12px;width:280px;max-height:calc(100% - 24px);overflow:auto;background:rgba(20,20,24,.95);border:1px solid rgba(255,255,255,.1);border-radius:12px;padding:12px;display:grid;gap:6px;word-break:break-all}
.mv-info b{color:#aaa;font-weight:500;display:block;font-size:11px}
.mv-strip{display:flex;gap:6px;overflow-x:auto;padding:8px 14px;border-top:1px solid rgba(255,255,255,.08)}
.mv-th{flex:0 0 56px;height:56px;border-radius:8px;overflow:hidden;background:#222;border:2px solid transparent;cursor:pointer;display:grid;place-items:center;font-size:18px}
.mv-th.on{border-color:#fff} .mv-th img,.mv-th video{width:100%;height:100%;object-fit:cover} .mv-th.au{background:linear-gradient(135deg,rgba(139,92,246,.45),rgba(139,92,246,.15));color:#ddd6fe}
.mv-toast{position:absolute;bottom:16px;left:50%;transform:translateX(-50%);background:#10b981;color:#fff;padding:6px 14px;border-radius:999px}`;

    let st = null;
    const state = { items: [], i: 0, zoom: 1, rot: 0, info: false, vol: 1, muted: false, rate: 1 };
    let au = null; // trình nghe audio đang mở
    const ICON = {
        note: '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>',
        play: '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.4-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"/></svg>',
        pause: '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><rect x="6" y="4.5" width="4" height="15" rx="1.2"/><rect x="14" y="4.5" width="4" height="15" rx="1.2"/></svg>',
        vol: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="M15.5 8.5a5 5 0 0 1 0 7"/><path d="M19 5a10 10 0 0 1 0 14"/></svg>',
        mute: '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 5 6 9H2v6h4l5 4V5z"/><path d="m22 9-6 6"/><path d="m16 9 6 6"/></svg>',
    };
    const RATES = [0.75, 1, 1.25, 1.5, 2];
    const clock = (t) => { t = Math.max(0, Math.floor(Number(t) || 0)); const h = Math.floor(t / 3600), m = Math.floor(t / 60) % 60, s = String(t % 60).padStart(2, '0'); return h ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`; };

    function ensure() {
        if (st) return;
        const s = document.createElement('style'); s.textContent = css; document.head.appendChild(s);
        st = document.createElement('div'); st.className = 'mv'; st.hidden = true; document.body.appendChild(st);
        st.addEventListener('click', onClick);
        document.addEventListener('keydown', (e) => {
            if (st.hidden) return;
            const field = e.target.closest?.('input, textarea, select, [contenteditable]');
            if (au && !field && (e.key === ' ' || e.key.toLowerCase() === 'k')) { e.preventDefault(); if (e.target.closest?.('button')) e.target.blur(); au.toggle(); return; }
            if (au && !field && e.key.toLowerCase() === 'j') { au.seek(-5); return; }
            if (au && !field && e.key.toLowerCase() === 'l') { au.seek(5); return; }
            if (au && !field && e.key.toLowerCase() === 'm') { au.mute(); return; }
            if (!au && e.key === ' ' && !field) { const v = st.querySelector('.mv-stage video'); if (v && e.target !== v) { e.preventDefault(); v.paused ? v.play() : v.pause(); } return; }
            if (field && e.key !== 'Escape') return;
            if (e.key === 'Escape') close();
            else if (e.key === 'ArrowLeft') go(-1);
            else if (e.key === 'ArrowRight') go(1);
            else if (e.key === '+' || e.key === '=') zoom(0.25);
            else if (e.key === '-') zoom(-0.25);
            else if (e.key === '0') { state.zoom = 1; state.rot = 0; apply(); }
            else if (e.key.toLowerCase() === 'r') { state.rot = (state.rot + 90) % 360; apply(); }
            else if (e.key.toLowerCase() === 'i') { state.info = !state.info; render(); }
        });
    }
    const cur = () => state.items[state.i];
    function apply() { const img = st.querySelector('.mv-stage img'); if (img) img.style.transform = `scale(${state.zoom}) rotate(${state.rot}deg)`; }
    function zoom(d) { state.zoom = Math.min(6, Math.max(0.25, state.zoom + d)); apply(); }
    function go(d) { if (state.items.length < 2) return; state.i = (state.i + d + state.items.length) % state.items.length; state.zoom = 1; state.rot = 0; render(); }
    function toast(t) { const el = document.createElement('div'); el.className = 'mv-toast'; el.textContent = t; st.querySelector('.mv-stage').appendChild(el); setTimeout(() => el.remove(), 1400); }
    function copy(t, msg) { navigator.clipboard?.writeText(t).then(() => toast(msg)); }

    function body(m) {
        if (m.type === 'image') return `<img src="${esc(m.src)}" alt="" draggable="false">`;
        if (m.type === 'video') return `<video src="${esc(m.src)}" controls autoplay playsinline></video>`;
        if (m.type === 'audio') return `<div class="mv-au">
  <div class="mv-au-head"><span class="mv-au-ico">${ICON.note}</span><div style="min-width:0"><div class="mv-au-title" title="${esc(m.name)}">${esc(m.name)}</div><div class="mv-au-sub">${esc(m.meta || 'Audio')}</div></div></div>
  <div class="mv-au-wave" title="Bấm / kéo để tua"><canvas></canvas><span class="mv-au-note">Đang tải sóng âm…</span></div>
  <div class="mv-au-time"><span class="mv-au-cur">0:00</span><span class="mv-au-dur">–:––</span></div>
  <div class="mv-au-ctrl">
    <button class="mv-btn mv-au-skip" data-mv="back" title="Lùi 5 giây (J)">−5s</button>
    <button class="mv-au-play" data-mv="play" title="Phát / dừng (Space)">${ICON.play}</button>
    <button class="mv-btn mv-au-skip" data-mv="fwd" title="Tới 5 giây (L)">+5s</button>
    <span class="mv-au-grow"></span>
    <span class="mv-au-vol"><button class="mv-btn" data-mv="mute" title="Tắt / bật tiếng (M)" style="padding:0 7px">${state.muted ? ICON.mute : ICON.vol}</button><input type="range" min="0" max="1" step="0.05" value="${state.muted ? 0 : state.vol}" aria-label="Âm lượng"></span>
    <span class="mv-au-rates" title="Tốc độ phát">${RATES.map((r) => `<button class="mv-btn ${r === state.rate ? 'on' : ''}" data-mv="rate" data-rate="${r}">${r}×</button>`).join('')}</span>
  </div>
  <audio src="${esc(m.src)}" preload="auto"></audio>
</div>`;
        return `<div class="mv-file"><span style="font-size:56px">📄</span><span>${esc(m.name)}</span><a class="mv-btn" href="${esc(m.src)}" target="_blank" rel="noopener">Mở file</a></div>`;
    }
    function thumb(m, k) {
        const inner = m.type === 'image' ? `<img src="${esc(m.src)}" loading="lazy" alt="">` : m.type === 'video' ? `<video src="${esc(m.src)}#t=0.5" muted preload="metadata"></video>` : (m.type === 'audio' ? ICON.note : '📄');
        return `<button type="button" class="mv-th ${m.type === 'audio' ? 'au' : ''} ${k === state.i ? 'on' : ''}" data-mv="pick" data-k="${k}" title="${esc(m.name)}">${inner}</button>`;
    }
    function render() {
        const m = cur(); if (!m) return;
        const keep = au && au.src === m.src ? au.snap() : null; // vẽ lại cùng file (bật bảng thông tin) thì phát tiếp
        stopMedia();
        const many = state.items.length > 1;
        st.innerHTML = `
<div class="mv-top">
  <span class="mv-name" title="${esc(m.name)}">${esc(m.name)}</span><span style="opacity:.6">${state.i + 1} / ${state.items.length}</span>
  ${m.type === 'image' ? `<button class="mv-btn" data-mv="zout" title="Thu nhỏ (−)">−</button><button class="mv-btn" data-mv="zin" title="Phóng to (+)">+</button><button class="mv-btn" data-mv="reset" title="Vừa khung (0)">⤢</button><button class="mv-btn" data-mv="rot" title="Xoay (R)">⟳</button>` : ''}
  <button class="mv-btn" data-mv="copy" title="Copy link">🔗 Copy link</button>
  <a class="mv-btn" href="${esc(m.src)}" download="${esc(m.name)}" title="Tải về">⬇ Tải về</a>
  <a class="mv-btn" href="${esc(m.src)}" target="_blank" rel="noopener" title="Mở tab mới">↗</a>
  <button class="mv-btn ${state.info ? 'on' : ''}" data-mv="info" title="Thông tin (I)">ⓘ</button>
  <button class="mv-btn" data-mv="close" title="Đóng (Esc)">✕</button>
</div>
<div class="mv-stage">${body(m)}
  ${many ? '<button class="mv-nav mv-prev" data-mv="prev" title="Trước (←)">‹</button><button class="mv-nav mv-next" data-mv="next" title="Sau (→)">›</button>' : ''}
  ${state.info ? `<div class="mv-info"><div><b>Tên</b>${esc(m.name)}</div><div><b>Loại</b>${esc(m.type)}</div><div class="mv-dim"><b>Kích thước</b>…</div>${m.meta ? `<div><b>Ghi chú</b>${esc(m.meta)}</div>` : ''}<div><b>Link</b>${esc(m.src)}</div><button class="mv-btn" data-mv="copyname">Copy tên</button></div>` : ''}
</div>
${many ? `<div class="mv-strip">${state.items.map(thumb).join('')}</div>` : '<div></div>'}`;
        apply();
        const strip = st.querySelector('.mv-th.on'); strip?.scrollIntoView({ inline: 'center', block: 'nearest' });
        if (state.info) {
            const dim = st.querySelector('.mv-dim');
            const media = st.querySelector('.mv-stage img, .mv-stage video, .mv-stage audio');
            const show = () => { const p = []; if (media?.naturalWidth) p.push(media.naturalWidth + '×' + media.naturalHeight); if (media?.videoWidth) p.push(media.videoWidth + '×' + media.videoHeight); if (media?.duration && isFinite(media.duration)) p.push(Math.round(media.duration) + ' giây'); dim.innerHTML = '<b>Kích thước</b>' + (p.join(' · ') || '—'); };
            media ? (media.complete || media.readyState > 0 ? show() : media.addEventListener(media.tagName === 'IMG' ? 'load' : 'loadedmetadata', show, { once: true })) : show();
            fetch(m.src, { method: 'HEAD' }).then((r) => { const n = +r.headers.get('content-length'); if (n) dim.insertAdjacentHTML('beforeend', ' · ' + (n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB')); }).catch(() => {});
        }
        if (m.type === 'audio') au = player(st.querySelector('.mv-au'), m, keep);
        const img = st.querySelector('.mv-stage img');
        if (img) img.addEventListener('wheel', (e) => { e.preventDefault(); zoom(e.deltaY < 0 ? 0.2 : -0.2); }, { passive: false });
    }
    // dừng mọi thứ đang phát trước khi đổi mục / đóng
    function stopMedia() {
        if (au) { au.destroy(); au = null; }
        st?.querySelectorAll('.mv-stage video, .mv-stage audio').forEach((x) => { try { x.pause(); x.removeAttribute('src'); x.load(); } catch (_) {} });
    }

    // trình nghe audio: <audio> ẩn + canvas sóng âm (giải mã bằng Web Audio; không được thì vẽ thanh tiến trình)
    function player(root, m, keep) {
        const a = root.querySelector('audio'), wave = root.querySelector('.mv-au-wave'), cv = wave.querySelector('canvas'), note = wave.querySelector('.mv-au-note');
        const btn = root.querySelector('.mv-au-play'), ico = root.querySelector('.mv-au-ico'), cur = root.querySelector('.mv-au-cur'), total = root.querySelector('.mv-au-dur');
        const vol = root.querySelector('.mv-au-vol input'), muteBtn = root.querySelector('[data-mv="mute"]');
        const ctl = new AbortController();
        let peaks = null, raf = 0, drag = false, hover = -1, dead = false;
        a.volume = state.vol; a.muted = state.muted; a.playbackRate = state.rate;

        const dur = () => (isFinite(a.duration) ? a.duration : 0);
        function draw() {
            const w = wave.clientWidth, h = wave.clientHeight, r = window.devicePixelRatio || 1;
            if (!w) return;
            if (cv.width !== Math.round(w * r)) { cv.width = Math.round(w * r); cv.height = Math.round(h * r); }
            const g = cv.getContext('2d'); g.setTransform(r, 0, 0, r, 0, 0); g.clearRect(0, 0, w, h);
            const p = dur() ? a.currentTime / dur() : 0, px = p * w, mid = h / 2;
            if (peaks) {
                const step = 4, n = Math.floor(w / step);
                for (let k = 0; k < n; k++) {
                    const v = peaks[Math.floor(k * peaks.length / n)] || 0, bh = Math.max(2, v * (h - 6)), x = k * step;
                    g.fillStyle = x < px ? '#a78bfa' : (hover >= 0 && x < hover ? 'rgba(255,255,255,.45)' : 'rgba(255,255,255,.22)');
                    g.beginPath(); g.roundRect ? g.roundRect(x, mid - bh / 2, step - 1.5, bh, 1.5) : g.rect(x, mid - bh / 2, step - 1.5, bh); g.fill();
                }
            } else {
                g.fillStyle = 'rgba(255,255,255,.16)'; g.beginPath(); g.roundRect ? g.roundRect(0, mid - 3, w, 6, 3) : g.rect(0, mid - 3, w, 6); g.fill();
                if (hover >= 0) { g.fillStyle = 'rgba(255,255,255,.28)'; g.fillRect(0, mid - 3, hover, 6); }
                g.fillStyle = '#a78bfa'; g.beginPath(); g.roundRect ? g.roundRect(0, mid - 3, Math.max(6, px), 6, 3) : g.rect(0, mid - 3, px, 6); g.fill();
            }
            g.fillStyle = '#fff'; g.fillRect(Math.min(w - 2, px), peaks ? 4 : mid - 9, 2, peaks ? h - 8 : 18);
            cur.textContent = clock(a.currentTime);
        }
        function loop() { draw(); raf = a.paused ? 0 : requestAnimationFrame(loop); }
        function sync() {
            btn.innerHTML = a.paused ? ICON.play : ICON.pause; ico.classList.toggle('on', !a.paused);
            if (!a.paused && !raf) raf = requestAnimationFrame(loop);
            draw();
        }
        a.addEventListener('play', sync); a.addEventListener('pause', sync); a.addEventListener('ended', sync);
        a.addEventListener('timeupdate', () => { if (!raf) draw(); });
        a.addEventListener('loadedmetadata', () => { total.textContent = clock(dur()); draw(); });
        a.addEventListener('error', () => { if (dead) return; note.textContent = 'Không phát được file audio này — thử “Mở tab mới” hoặc tải về.'; note.style.opacity = '.8'; });

        const at = (e) => { const b = wave.getBoundingClientRect(); return Math.min(1, Math.max(0, (e.clientX - b.left) / b.width)); };
        wave.addEventListener('pointerdown', (e) => { drag = true; wave.setPointerCapture(e.pointerId); if (dur()) a.currentTime = at(e) * dur(); draw(); });
        wave.addEventListener('pointermove', (e) => { hover = at(e) * wave.clientWidth; if (drag && dur()) a.currentTime = at(e) * dur(); if (!raf) draw(); });
        wave.addEventListener('pointerup', () => { drag = false; });
        wave.addEventListener('pointerleave', () => { hover = -1; if (!raf) draw(); });
        vol.addEventListener('input', () => { state.vol = +vol.value; state.muted = state.vol === 0; a.volume = state.vol || 0; a.muted = state.muted; muteBtn.innerHTML = state.muted ? ICON.mute : ICON.vol; });
        const ro = window.ResizeObserver ? new ResizeObserver(() => draw()) : null; ro?.observe(wave);

        // sóng âm: tải file + decodeAudioData (cần CORS); lỗi thì giữ thanh tiến trình
        (async () => {
            try {
                const AC = window.AudioContext || window.webkitAudioContext; if (!AC) throw 0;
                const res = await fetch(m.src, { signal: ctl.signal, mode: 'cors' });
                if (!res.ok || +res.headers.get('content-length') > 60 * 1048576) throw 0;
                const buf = await res.arrayBuffer();
                const ac = new AC(); const audio = await ac.decodeAudioData(buf); ac.close?.();
                if (dead) return;
                const N = 600, len = audio.length, out = new Float32Array(N), chs = Math.min(2, audio.numberOfChannels);
                for (let c = 0; c < chs; c++) {
                    const d = audio.getChannelData(c), size = Math.max(1, Math.floor(len / N));
                    for (let k = 0; k < N; k++) { let mx = 0; const s0 = k * size, s1 = Math.min(len, s0 + size); for (let j = s0; j < s1; j += 16) { const v = Math.abs(d[j]); if (v > mx) mx = v; } if (mx > out[k]) out[k] = mx; }
                }
                const top = Math.max(...out) || 1; peaks = out.map((v) => Math.pow(v / top, 0.8));
                note.remove(); if (!dur()) total.textContent = clock(audio.duration); draw();
            } catch (_) { if (!dead && note.isConnected) note.textContent = ''; draw(); }
        })();

        if (keep) { a.currentTime = keep.t; if (keep.playing) a.play().catch(() => {}); } else a.play().catch(() => {});
        sync();
        return {
            src: m.src, snap: () => ({ t: a.currentTime, playing: !a.paused }),
            toggle: () => (a.paused ? a.play().catch(() => {}) : a.pause()),
            seek: (s) => { if (dur()) { a.currentTime = Math.min(dur(), Math.max(0, a.currentTime + s)); draw(); } },
            mute: () => { state.muted = !state.muted; if (!state.muted && !state.vol) state.vol = 1; a.muted = state.muted; a.volume = state.vol; vol.value = state.muted ? 0 : state.vol; muteBtn.innerHTML = state.muted ? ICON.mute : ICON.vol; },
            rate: (r) => { state.rate = r; a.playbackRate = r; root.querySelectorAll('[data-rate]').forEach((b) => b.classList.toggle('on', +b.dataset.rate === r)); },
            destroy: () => { dead = true; ctl.abort(); cancelAnimationFrame(raf); ro?.disconnect(); a.pause(); a.removeAttribute('src'); a.load(); },
        };
    }

    function onClick(e) {
        const a = e.target.closest('[data-mv]')?.dataset.mv;
        if (!a) { if (e.target.classList.contains('mv-stage')) close(); return; }
        ({ close, prev: () => go(-1), next: () => go(1), zin: () => zoom(0.25), zout: () => zoom(-0.25), reset: () => { state.zoom = 1; state.rot = 0; apply(); },
            rot: () => { state.rot = (state.rot + 90) % 360; apply(); }, info: () => { state.info = !state.info; render(); },
            play: () => au?.toggle(), back: () => au?.seek(-5), fwd: () => au?.seek(5), mute: () => au?.mute(),
            rate: () => au?.rate(+e.target.closest('[data-rate]').dataset.rate),
            copy: () => copy(cur().src, 'Đã copy link'), copyname: () => copy(cur().name, 'Đã copy tên'),
            pick: () => { state.i = +e.target.closest('[data-k]').dataset.k; state.zoom = 1; state.rot = 0; render(); } })[a]?.();
    }
    function open(items, i = 0) {
        ensure();
        state.items = items.map((x) => ({ src: x.src, type: x.type || guess(x.src), name: x.name || decodeURIComponent(String(x.src).split('/').pop().split('?')[0]), meta: x.meta || '' }));
        state.i = Math.max(0, Math.min(i, state.items.length - 1)); state.zoom = 1; state.rot = 0;
        st.hidden = false; document.documentElement.style.overflow = 'hidden'; render();
    }
    function close() { if (!st) return; stopMedia(); st.hidden = true; st.innerHTML = ''; document.documentElement.style.overflow = ''; }
    document.addEventListener('click', (e) => {
        const el = e.target.closest('[data-media]');
        if (!el || e.target.closest('[data-media-skip]') || e.metaKey || e.ctrlKey) return;
        e.preventDefault();
        const group = [...document.querySelectorAll(`[data-media="${CSS.escape(el.dataset.media)}"]`)];
        open(group.map((g) => ({ src: g.dataset.src, type: g.dataset.type, name: g.dataset.name, meta: g.dataset.meta })), group.indexOf(el));
    });
    window.MediaViewer = { open, close, guess };
})();
