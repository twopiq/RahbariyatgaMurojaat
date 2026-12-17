{{-- Qishki qor effekti: faqat dekabr–fevral oylarida; foydalanuvchi o‘chirib qo‘yishi mumkin. --}}
<style>
canvas#snow{position:fixed;inset:0;width:100%;height:100%;z-index:1;pointer-events:none}
header .in,.wrap{position:relative;z-index:2}
.snowbtn{position:fixed;right:14px;bottom:14px;z-index:3;width:34px;height:34px;border-radius:50%;border:1px solid rgba(255,255,255,.7);background:rgba(255,255,255,.55);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);color:#2f6fb0;display:none;align-items:center;justify-content:center;cursor:pointer;padding:0;opacity:.6;transition:opacity .3s,background .3s}
.snowbtn:hover,.snowbtn:focus-visible{opacity:1;background:#fff}
.snowbtn svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.6;stroke-linecap:round}
.snowbtn.off{color:#8b95a7}
.snowbtn.off .sl{display:block}.snowbtn .sl{display:none}
</style>
<canvas id="snow" aria-hidden="true"></canvas>
<button type="button" class="snowbtn" id="snowbtn" aria-pressed="true" title="{{ $t('snow_on') }}" aria-label="{{ $t('snow_on') }}" data-on="{{ $t('snow_on') }}" data-off="{{ $t('snow_off') }}">
  <svg viewBox="0 0 24 24"><path d="M12 3v18M4.2 7.5l15.6 9M19.8 7.5l-15.6 9M9.5 4.5L12 6.5l2.5-2M9.5 19.5L12 17.5l2.5 2"/><path class="sl" d="M4 20L20 4" stroke="#b91c1c"/></svg>
</button>
<script>
(() => {
  const m = new Date().getMonth();
  if (!(m === 11 || m <= 1)) return;                       // faqat dekabr, yanvar, fevral
  const cv = document.getElementById('snow'), btn = document.getElementById('snowbtn'), ctx = cv.getContext('2d');
  btn.style.display = 'flex';
  let on = true;
  try { on = localStorage.getItem('snow') !== 'off'; } catch (e) {}
  const R = (a, b) => a + Math.random() * (b - a), TAU = Math.PI * 2;
  let W = 0, H = 0, DPR = 1, P = [], T = 0, last = performance.now(), gust = null, nextGust = 2;

  function sprite(w, draw) {
    const c = document.createElement('canvas'), S = 3; c.width = c.height = Math.ceil(w * S);
    const x = c.getContext('2d'); x.scale(S, S); x.translate(w / 2, w / 2); draw(x, w); return {c, w};
  }
  function crystal(x, w, simple) {
    const r = w * .46; x.lineCap = 'round'; x.strokeStyle = 'rgba(255,255,255,.98)';
    x.shadowColor = 'rgba(80,130,190,.55)'; x.shadowBlur = 2;
    const br = simple ? [[.36, .28, .3], [.62, .22, .28]] : [[.3, .3, .26], [.52, .24, .24], [.74, .16, .2]];
    for (let i = 0; i < 6; i++) {
      x.save(); x.rotate(i * Math.PI / 3); x.lineWidth = Math.max(.9, w / 20);
      x.beginPath(); x.moveTo(0, 0); x.lineTo(0, -r); x.stroke(); x.lineWidth = Math.max(.6, w / 30);
      for (const [t, len, ang] of br) {
        const by = -r * t, bl = r * len; x.beginPath();
        x.moveTo(0, by); x.lineTo(Math.sin(ang * 2) * bl * 1.4, by - Math.cos(ang * 2) * bl);
        x.moveTo(0, by); x.lineTo(-Math.sin(ang * 2) * bl * 1.4, by - Math.cos(ang * 2) * bl); x.stroke();
      }
      x.restore();
    }
  }
  function dot(x, w, hard) {
    const g = x.createRadialGradient(0, 0, 0, 0, 0, w / 2);
    g.addColorStop(0, 'rgba(255,255,255,1)'); g.addColorStop(hard, 'rgba(255,255,255,.88)'); g.addColorStop(1, 'rgba(255,255,255,0)');
    x.fillStyle = g; x.beginPath(); x.arc(0, 0, w / 2, 0, TAU); x.fill();
  }
  const SP = [sprite(26, (x, w) => crystal(x, w, 0)), sprite(20, (x, w) => crystal(x, w, 1)), sprite(16, (x, w) => crystal(x, w, 1)),
              sprite(10, (x, w) => dot(x, w, .6)), sprite(7, (x, w) => dot(x, w, .55)), sprite(4.5, (x, w) => dot(x, w, .5))];
  const pick = () => { const r = Math.random(); return r < .05 ? 0 : r < .14 ? 1 : r < .26 ? 2 : r < .56 ? 3 : r < .84 ? 4 : 5; };
  const noise = (x, y, t, s) => (Math.sin(x + t * .7 + s) + Math.sin(y * 1.3 - t * .5 + s * 1.7) + Math.sin((x + y) * .7 + t * .3 + s * 2.3)) / 3;

  function make(spread) {
    const z = R(.6, 1.15), i = pick();
    return {sp: SP[i], z, x: R(-30, W + 30), y: spread ? R(-30, H) : R(-50, -10), vx: 0, vy: 0, ph: R(0, TAU), swf: R(.7, 1.6),
            sw: R(5, 16), fall: R(26, 54) * (.6 + z * .5), vr: R(-.6, .6), rot: R(0, TAU), sc: z * R(.8, 1.15) * (W < 700 ? 1 : 1.1),
            al: .55 + .4 * Math.min(1, z / 1.1), fade: 0};
  }
  function resize() {
    DPR = Math.min(1.75, window.devicePixelRatio || 1); W = innerWidth; H = innerHeight; cv.width = W * DPR; cv.height = H * DPR;
    const n = Math.round(Math.min(220, Math.max(60, W * H / 5500)));
    while (P.length < n) P.push(make(true)); P.length = Math.min(P.length, n);
  }
  function step(now) {
    requestAnimationFrame(step);
    const dt = Math.min(.05, (now - last) / 1000); last = now;
    ctx.setTransform(DPR, 0, 0, DPR, 0, 0); ctx.clearRect(0, 0, W, H);
    if (!on || document.hidden) return;
    T += dt; nextGust -= dt;
    if (nextGust <= 0) { const a = Math.random() < .5 ? R(-.3, .3) : Math.PI + R(-.3, .3); gust = {c: Math.cos(a), s: Math.sin(a), t0: T, v: R(380, 600), w: R(260, 420), k: R(50, 120)}; nextGust = R(4, 9); }
    for (const p of P) {
      p.fade = Math.min(1, p.fade + dt / 1.2); p.ph += dt * p.swf;
      const a = T * .045 + Math.sin(T * .11) * 2.4, s0 = 12 + 10 * Math.sin(T * .17) + 6 * Math.sin(T * .53);
      let wx = Math.cos(a) * s0 + noise(p.x * .0045, p.y * .0045, T * .8, 1) * 30 + noise(p.x * .02, p.y * .02, T * 1.9, 9) * 8;
      let wy = Math.sin(a) * s0 * .4 + noise(p.x * .0045, p.y * .0045, T * .8, 5) * 20;
      if (gust) { const d = p.x * gust.c + p.y * gust.s, f = (gust.c > 0 ? -gust.w : W + gust.w) + gust.c * (T - gust.t0) * gust.v * (gust.c > 0 ? 1 : 1), e = Math.exp(-(((d - f) / gust.w) ** 2)) * gust.k; wx += gust.c * e; wy += gust.s * e * .5; if (T - gust.t0 > 7) gust = null; }
      const tx = wx * .85 + Math.cos(p.ph) * p.sw, ty = wy * .7 + p.fall + Math.sin(p.ph * 1.3) * 5, k = 1 - Math.exp(-dt / .8);
      p.vx += (tx - p.vx) * k; p.vy += (ty - p.vy) * k; p.x += p.vx * dt; p.y += p.vy * dt; p.rot += (p.vr + p.vx * .012) * dt;
      if (p.x < -60 || p.x > W + 60 || p.y > H + 40) { p.fade = 0; if (p.x < -60) { p.x = W + 40; p.y = R(-20, H); } else if (p.x > W + 60) { p.x = -40; p.y = R(-20, H); } else { p.y = -30; p.x = R(-30, W + 30); } p.vx *= .3; p.vy *= .3; }
      ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.rot); ctx.globalAlpha = p.al * p.fade;
      const w = p.sp.w * p.sc; ctx.drawImage(p.sp.c, -w / 2, -w / 2, w, w); ctx.restore();
    }
  }
  function paint() { const t = btn.dataset[on ? 'on' : 'off']; btn.classList.toggle('off', !on); btn.setAttribute('aria-pressed', String(on)); btn.title = t; btn.setAttribute('aria-label', t); }
  btn.addEventListener('click', () => { on = !on; try { localStorage.setItem('snow', on ? 'on' : 'off'); } catch (e) {} paint(); });
  addEventListener('resize', resize); resize(); paint(); requestAnimationFrame(step);
})();
</script>
