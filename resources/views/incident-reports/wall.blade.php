<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Galaxy Cinema — Báo cáo tình trạng thiết bị</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<style>
@verbatim
  :root{
    --bg:#0a0e16; --surface:#121829; --surface2:#1a2235; --line:#28324a;
    --ink:#eaf0fb; --muted:#8696b4; --faint:#5b6b8a;
    --ok:#36c46b; --warn:#f2b63a; --serious:#f0863c; --crit:#ef4d4d;
    --brand:#e9b949; --accent:#3fa9f5;
    --ok-bg:rgba(54,196,107,.12); --warn-bg:rgba(242,182,58,.12);
    --serious-bg:rgba(240,134,60,.13); --crit-bg:rgba(239,77,77,.14);
  }
  @media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}}
  *{box-sizing:border-box;margin:0}
  html{font-size:clamp(8px,.72vw,28px)}
  body{background:var(--bg);color:var(--ink);
    font-family:"Segoe UI","Ubuntu","Noto Sans","DejaVu Sans",system-ui,-apple-system,Roboto,Arial,sans-serif;
    height:100vh;overflow:hidden;font-variant-numeric:tabular-nums;letter-spacing:.2px}
  .wall{height:100vh;display:grid;grid-template-rows:auto auto 1fr auto;gap:.7rem;padding:.8rem 1.1rem}
  .num{font-variant-numeric:tabular-nums lining-nums}
  svg text{font-family:inherit}
  ::-webkit-scrollbar{width:.5rem} ::-webkit-scrollbar-thumb{background:var(--line);border-radius:.3rem}

  .hdr{display:flex;align-items:center;gap:1.2rem;border-bottom:2px solid var(--line);padding-bottom:.55rem}
  .brand{display:flex;align-items:center;gap:.7rem;font-weight:800;font-size:1.8rem;letter-spacing:.5px}
  .brand .dot{width:1.4rem;height:1.4rem;border-radius:50%;background:var(--brand);box-shadow:0 0 1.1rem var(--brand)}
  .brand .logo{height:2.5rem;width:auto;display:block}
  .brand small{color:var(--muted);font-weight:600;font-size:.95rem;letter-spacing:3px;text-transform:uppercase}
  .hdr .spacer{flex:1}
  .clock{text-align:right;line-height:1}
  .clock .time{font-size:2.8rem;font-weight:800}
  .clock .date{color:var(--muted);font-size:1rem;margin-top:.2rem;text-transform:capitalize}
  .health{display:flex;align-items:center;gap:.6rem;padding:.6rem 1rem;border-radius:.7rem;
    background:var(--ok-bg);border:1px solid var(--ok);font-weight:800;font-size:1.2rem}
  .health .pulse{width:.95rem;height:.95rem;border-radius:50%;background:var(--ok);animation:pulse 2s infinite}
  @keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.4;transform:scale(.7)}}

  .kpis{display:grid;grid-template-columns:repeat(6,1fr);gap:.7rem}
  .kpi{background:var(--surface);border:1px solid var(--line);border-radius:.9rem;padding:.8rem 1rem;position:relative;overflow:hidden}
  .kpi .lab{color:var(--muted);font-size:.95rem;font-weight:600;text-transform:uppercase;letter-spacing:.8px}
  .kpi .val{font-size:3.4rem;font-weight:800;line-height:1.05;margin-top:.15rem}
  .kpi .sub{font-size:.92rem;color:var(--faint);margin-top:.15rem}
  .kpi .ic{position:absolute;right:.9rem;top:.8rem;font-size:1.5rem;opacity:.75}
  .kpi::before{content:"";position:absolute;left:0;top:0;bottom:0;width:.35rem;background:var(--accent)}
  .kpi.ok::before{background:var(--ok)} .kpi.warn::before{background:var(--warn)}
  .kpi.serious::before{background:var(--serious)} .kpi.crit::before{background:var(--crit)}
  .kpi.crit .val{color:var(--crit)} .kpi.warn .val{color:var(--warn)} .kpi.serious .val{color:var(--serious)} .kpi.ok .val{color:var(--ok)}
  .kpi.crit{background:linear-gradient(180deg,var(--crit-bg),var(--surface))}

  .main{display:grid;grid-template-columns:repeat(3,1fr);grid-template-rows:1.5fr 1fr 1fr;gap:.7rem;min-height:0}
  .hero{grid-column:1 / -1}
  .herobody{display:flex!important;gap:1rem;align-items:stretch}
  .tcard{flex:1;min-width:0;background:var(--surface2);border:1px solid var(--line);border-radius:.8rem;padding:.7rem .9rem;display:flex;flex-direction:column}
  .tcard .th{display:flex;align-items:center;gap:.5rem;font-size:1.3rem;font-weight:700;margin-bottom:.35rem}
  .tcard .th .tt{margin-left:auto;font-size:1.9rem;font-weight:800;color:var(--accent)}
  .trow{display:flex;align-items:center;gap:.8rem;flex:1;min-height:0}
  .tdonut{width:9.5rem;height:9.5rem;flex:none}
  .tleg{flex:1;min-width:0;overflow:auto;column-count:2;column-gap:1.1rem}
  .tlg{display:flex;align-items:center;gap:.45rem;padding:.22rem 0;font-size:1.02rem;break-inside:avoid}
  .tlg .sw{width:.85rem;height:.85rem;border-radius:.22rem;flex:none}
  .tlg .nm{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:var(--muted)}
  .tlg b{font-weight:800} .tlg .pc{color:var(--faint);width:2.8rem;text-align:right;font-size:.9rem}
  .panel{background:var(--surface);border:1px solid var(--line);border-radius:.9rem;display:flex;flex-direction:column;min-height:0;overflow:hidden}
  .panel>h2{font-size:1.15rem;font-weight:700;padding:.7rem .95rem;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:.55rem}
  .panel>h2 .tag{margin-left:auto;font-size:.88rem;color:var(--muted);font-weight:600}
  .panel .body{padding:.55rem .65rem;overflow:auto;flex:1;min-height:0}
  .split{display:grid;grid-template-rows:1fr 1fr;min-height:0}
  .split>section{display:flex;flex-direction:column;min-height:0;overflow:hidden}
  .split>section+section{border-top:1px solid var(--line)}
  .split h3{font-size:1.02rem;font-weight:700;padding:.55rem .95rem;display:flex;align-items:center;gap:.5rem}
  .split h3 .tag{margin-left:auto;font-size:.85rem;color:var(--muted);font-weight:600}
  .split .body{padding:.3rem .65rem .5rem;overflow:auto}
  .splitc{grid-template-rows:none;grid-template-columns:1fr 1fr}
  .splitc>section+section{border-top:none;border-left:1px solid var(--line)}

  .dtype{background:var(--surface2);border:1px solid var(--line);border-radius:.6rem;padding:.55rem .7rem;margin-bottom:.5rem}
  .dtype .top{display:flex;align-items:center;gap:.6rem}
  .dtype .top .nm{font-weight:700;font-size:1.05rem}
  .dtype .top b{margin-left:auto;font-size:1.7rem;font-weight:800;color:var(--accent)}
  .dtype .mdl{display:flex;justify-content:space-between;font-size:.9rem;color:var(--muted);padding:.12rem 0}
  .dtype .mdl span:last-child{color:var(--ink);font-weight:600}
  .donutwrap{display:flex;align-items:center;gap:.9rem;padding:.2rem 0 .3rem}
  .donut{width:9.5rem;height:9.5rem;flex:none}
  .dleg{flex:1;min-width:0}
  .dlg{display:flex;align-items:center;gap:.5rem;padding:.28rem 0}
  .dlg .sw{width:.95rem;height:.95rem;border-radius:.25rem;flex:none}
  .dlg .meta{flex:1;min-width:0}
  .dlg .nm{font-weight:700;font-size:1.02rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .dlg .dmini{color:var(--faint);font-size:.8rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .dlg b{font-weight:800;font-size:1.35rem}
  .dlg .pc{color:var(--muted);font-size:.92rem;width:2.8rem;text-align:right}

  .sites{display:grid;grid-template-columns:repeat(2,1fr);gap:.45rem}
  .site{background:var(--surface2);border:1px solid var(--line);border-left:.4rem solid var(--ok);border-radius:.55rem;padding:.55rem .7rem;display:flex;align-items:center;gap:.6rem}
  .site.warn{border-left-color:var(--warn)} .site.serious{border-left-color:var(--serious)} .site.crit{border-left-color:var(--crit)}
  .site .nm{font-weight:700;font-size:1rem} .site .mt{color:var(--muted);font-size:.85rem;margin-top:.1rem}
  .site .st{margin-left:auto;text-align:right}
  .site .st b{font-size:1.5rem;font-weight:800;display:block;line-height:1}
  .site.ok .st b{color:var(--ok)} .site.warn .st b{color:var(--warn)} .site.serious .st b{color:var(--serious)} .site.crit .st b{color:var(--crit)}
  .site .st small{color:var(--faint);font-size:.78rem}

  .row{display:flex;align-items:center;gap:.6rem;padding:.5rem .6rem;border-radius:.5rem}
  .row+.row{margin-top:.3rem} .row:nth-child(odd){background:rgba(255,255,255,.02)}
  .chip{min-width:4.2rem;text-align:center;font-weight:800;font-size:1.15rem;padding:.3rem .45rem;border-radius:.45rem}
  .chip.ok{background:var(--ok-bg);color:var(--ok)} .chip.warn{background:var(--warn-bg);color:var(--warn)}
  .chip.serious{background:var(--serious-bg);color:var(--serious)} .chip.crit{background:var(--crit-bg);color:var(--crit)}
  .row .meta{flex:1;min-width:0}
  .row .meta b{font-size:1.02rem;font-weight:700;display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .row .meta span{color:var(--muted);font-size:.85rem}

  .bar{margin:.45rem .15rem}
  .bar .t{display:flex;justify-content:space-between;font-size:.96rem;margin-bottom:.25rem}
  .bar .t b{font-weight:700} .bar .t span{color:var(--muted)}
  .bar .track{height:1rem;background:var(--surface2);border-radius:.5rem;overflow:hidden}
  .bar .fill{height:100%;border-radius:.5rem;background:linear-gradient(90deg,var(--serious),var(--crit))}

  .chart{display:flex;align-items:flex-end;gap:.35rem;height:8rem;padding:.3rem .2rem 0}
  .chart .col{flex:1;display:flex;flex-direction:column;align-items:center;gap:.25rem;height:100%;justify-content:flex-end}
  .chart .col .v{width:100%;background:var(--accent);border-radius:.3rem .3rem 0 0;min-height:.15rem}
  .chart .col .v.hot{background:var(--crit)}
  .chart .col .m{font-size:.78rem;color:var(--faint)}
  .chart .col .n{font-size:.8rem;color:var(--muted);font-weight:600}
  .ystat{display:grid;grid-template-columns:repeat(3,1fr);gap:.5rem;margin-top:.5rem}
  .ystat .s{background:var(--surface2);border:1px solid var(--line);border-radius:.55rem;padding:.5rem .6rem;text-align:center}
  .ystat .s b{display:block;font-size:1.7rem;font-weight:800}
  .ystat .s small{color:var(--muted);font-size:.82rem}

  .spare{display:flex;align-items:center;justify-content:space-around;gap:1rem;height:100%;padding:.4rem .6rem}
  .spare .big{text-align:center;flex:1}
  .spare .big+.big{border-left:1px solid var(--line)}
  .spare .big .si{font-size:1.7rem;opacity:.85;margin-bottom:.35rem}
  .spare .big b{display:block;font-size:3.1rem;font-weight:800;color:var(--brand);line-height:1}
  .spare .big small{color:var(--muted);font-size:.98rem;margin-top:.4rem;display:block}
  .spare .big.val b{font-size:2.3rem}

  .foot{background:var(--surface);border:1px solid var(--line);border-radius:.8rem;display:flex;align-items:center;gap:1rem;padding:.5rem .9rem;overflow:hidden}
  .foot .lead{display:flex;align-items:center;gap:.55rem;font-weight:800;color:var(--crit);white-space:nowrap;font-size:1.05rem}
  .foot .lead .b{width:.85rem;height:.85rem;border-radius:50%;background:var(--crit);animation:pulse 1.4s infinite}
  .ticker{flex:1;overflow:hidden;white-space:nowrap;-webkit-mask-image:linear-gradient(90deg,transparent,#000 3%,#000 97%,transparent)}
  .ticker .track{display:inline-block;padding-left:100%;animation:scroll 48s linear infinite}
  .ticker .it{display:inline-block;margin:0 2rem;font-size:1.05rem}
  .ticker .it b{color:var(--ink)} .ticker .it .c{color:var(--accent);font-weight:700} .ticker .it .d{color:var(--muted)}
  .ticker .it .s-open{color:var(--warn);font-weight:700} .ticker .it .s-done{color:var(--ok);font-weight:700}
  @keyframes scroll{from{transform:translateX(0)}to{transform:translateX(-100%)}}
  .stamp{color:var(--faint);font-size:.85rem;white-space:nowrap;display:flex;align-items:center;gap:.45rem}
  .stamp .live{width:.6rem;height:.6rem;border-radius:50%;background:var(--ok)}
  .stamp.stale .live{background:var(--crit)}
  .src{position:fixed;right:.5rem;bottom:.35rem;font-size:.72rem;color:var(--faint);background:rgba(0,0,0,.35);padding:.15rem .5rem;border-radius:.4rem;letter-spacing:.5px}

  .lsrc{margin-top:.6rem;border-top:1px solid var(--line);padding-top:.55rem}
  .lsrc .h{font-size:1rem;font-weight:700;margin-bottom:.45rem;display:flex;gap:.45rem;align-items:center}
  .lsbar{display:flex;height:1.1rem;border-radius:.55rem;overflow:hidden;background:var(--surface2);margin-bottom:.5rem}
  .lsbar i{display:block;height:100%}
  .lsrow{display:flex;align-items:center;gap:.5rem;font-size:1rem;padding:.18rem 0}
  .lsrow .sw{width:.9rem;height:.9rem;border-radius:.25rem;flex:none}
  .lsrow .nm{color:var(--muted)} .lsrow b{margin-left:auto;font-weight:800;font-size:1.25rem}
@endverbatim
</style>
</head>
<body>
<div class="wall">
  <header class="hdr">
    <div class="brand"><img class="logo" alt="Galaxy Cinema" src="data:image/png;base64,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">GALAXY CINEMA<small>Báo cáo tình trạng thiết bị</small></div>
    <div class="spacer"></div>
    <div class="health" id="health"><span class="pulse"></span><span id="healthText">ĐANG TẢI…</span></div>
    <div class="clock"><div class="time num" id="clk">--:--:--</div><div class="date" id="dte">—</div></div>
  </header>

  <section class="kpis" id="kpis"></section>

  <section class="main">
    <div class="panel hero"><h2>🖥️ Thiết bị theo loại <span class="tag">theo category · model</span></h2>
      <div class="body herobody" id="dtypes"></div></div>
    <div class="panel"><h2>📜 Cert sắp hết hạn <span class="tag">theo hạn</span></h2><div class="body" id="certs"></div></div>
    <div class="panel"><h2>📈 Sự cố &amp; suất hủy theo tháng <span class="tag" id="yr"></span></h2>
      <div class="body"><div class="chart" id="chart"></div><div class="ystat" id="ystat"></div></div></div>
    <div class="panel split splitc">
      <section><h3>🔧 Part hay hỏng <span class="tag">loại bảo trì · 90 ngày</span></h3><div class="body" id="fails"></div></section>
      <section><h3>🖥️ Model hay hỏng <span class="tag">90 ngày</span></h3><div class="body" id="failm"></div></section>
    </div>
    <div class="panel"><h2>💡 Nguồn sáng máy chiếu <span class="tag" id="lsTag"></span></h2><div class="body" id="lightsrc"></div></div>
    <div class="panel"><h2>🔆 Bóng đèn sắp thay <span class="tag">theo giờ</span></h2><div class="body" id="lamps"></div></div>
    <div class="panel"><h2>📦 Kho spare part <span class="tag" id="spareTag"></span></h2>
      <div class="body"><div class="spare" id="spare"></div></div></div>
  </section>

  <footer class="foot">
    <div class="lead"><span class="b"></span>SỰ CỐ GẦN ĐÂY</div>
    <div class="ticker"><div class="track" id="feed"></div></div>
    <div class="stamp" id="stamp"><span class="live"></span>cập nhật <b id="upd" class="num">—</b> · làm mới sau <b id="cd" class="num">60</b>s</div>
  </footer>

  <div class="src" id="src">Snipe-IT</div>
</div>

<script>window.WALL_ENDPOINT = "{{ route('incident-reports.wall-data') }}";</script>
@verbatim
<script>
const $ = id => document.getElementById(id);
const MON = ["T1","T2","T3","T4","T5","T6","T7","T8","T9","T10","T11","T12"];
const DOW = ["Chủ nhật","Thứ hai","Thứ ba","Thứ tư","Thứ năm","Thứ sáu","Thứ bảy"];
const esc = s => String(s==null?"":s).replace(/[&<>]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]));
const vnd = n => Math.round(Number(n)||0).toLocaleString('vi-VN') + ' ₫';
const pad = x => String(x).padStart(2,"0");

function certClass(d){ return d<=7?"crit":d<=14?"serious":d<=30?"warn":"ok"; }
const stOrder = {crit:0,serious:1,warn:2,ok:3};

function renderBars(id, list){
  const el=$(id); if(!el) return;
  const arr=list||[];
  const mx=Math.max(1, ...arr.map(f=>f.n||0));
  el.innerHTML = arr.map(f=>`<div class="bar"><div class="t"><b>${esc(f.nm)}</b><span>${f.n} sự cố</span></div>
    <div class="track"><div class="fill" style="width:${Math.round((f.n||0)/mx*100)}%"></div></div></div>`).join("")
    || `<div class="row"><div class="meta"><span>Không có dữ liệu 90 ngày.</span></div></div>`;
}

function renderDeviceTypes(types){
  const el=$("dtypes"); if(!el) return;
  const arr=types||[];
  if(!arr.length){ el.innerHTML=`<div class="row"><div class="meta"><span>Chưa có category Projector/Server/Processor.</span></div></div>`; return; }
  const pal=['#4f8cf0','#36c46b','#e0a93f','#a07cf0','#2bb8c4','#ef6d6d','#8bd34f','#f08a3c','#c77dff','#4dd0e1','#f2b63a','#9aa7bd'];
  el.innerHTML = arr.map(t=>{
    const total=t.count||0;
    const models=(t.models||[]);
    const R=50,C=2*Math.PI*R,cx=64,cy=64,sw=20; let off=0;
    const segs=models.map((m,i)=>{
      const len=total?((m.n||0)/total)*C:0;
      const c=`<circle cx="${cx}" cy="${cy}" r="${R}" fill="none" stroke="${pal[i%pal.length]}" stroke-width="${sw}" stroke-dasharray="${len} ${C-len}" stroke-dashoffset="${-off}" transform="rotate(-90 ${cx} ${cy})"/>`;
      off+=len; return c;
    }).join("");
    const leg=models.map((m,i)=>{
      const c=pal[i%pal.length];
      return `<div class="tlg"><span class="sw" style="background:${c}"></span><span class="nm">${esc(m.model)}</span><b class="num" style="color:${c}">${m.n}</b></div>`;
    }).join("");
    return `<div class="tcard">
      <div class="th">${t.ic||'🖥️'} <b>${esc(t.type)}</b><span class="tt num">${total}</span></div>
      <div class="trow">
        <svg viewBox="0 0 128 128" class="tdonut"><circle cx="${cx}" cy="${cy}" r="${R}" fill="none" stroke="var(--surface2)" stroke-width="${sw}"/>${segs}
          <text x="64" y="60" text-anchor="middle" fill="var(--ink)" font-size="27" font-weight="800">${total}</text>
          <text x="64" y="78" text-anchor="middle" fill="var(--muted)" font-size="10">thiết bị</text></svg>
        <div class="tleg">${leg}</div>
      </div></div>`;
  }).join("");
}

function renderLightSources(ls){
  const el = $("lightsrc"); if(!el) return;
  const tag=$("lsTag");
  if(!ls || !ls.total){ el.innerHTML=`<div class="row"><div class="meta"><span>Chưa gán nguồn sáng cho máy chiếu.</span></div></div>`; if(tag) tag.textContent=''; return; }
  if(tag) tag.textContent=ls.total+' máy';
  const parts=[{k:'laser',lab:'Laser (gốc)',c:'var(--accent)'},{k:'upgraded',lab:'Xenon → Laser',c:'var(--ok)'},{k:'xenon',lab:'Xenon',c:'var(--brand)'}];
  const total=ls.total||0;
  const seg=parts.map(p=>`<i style="width:${total?((ls[p.k]||0)/total*100):0}%;background:${p.c}"></i>`).join("");
  const rows=parts.map(p=>`<div class="lsrow"><span class="sw" style="background:${p.c}"></span><span class="nm">${p.lab}</span><b class="num">${ls[p.k]||0}</b></div>`).join("");
  const unk = ls.unknown ? `<div class="lsrow"><span class="sw" style="background:var(--faint)"></span><span class="nm">Chưa phân loại</span><b class="num">${ls.unknown}</b></div>` : "";
  el.innerHTML=`<div class="lsbar">${seg}</div>${rows}${unk}`;
}

function renderLamps(list){
  const el=$("lamps"); if(!el) return;
  const arr=list||[];
  el.innerHTML = arr.map(l=>{
    const cl = l.state==='over' ? 'crit' : 'warn';
    const txt = l.pct!=null ? l.pct+'%' : '—';
    return `<div class="row"><div class="chip ${cl}">${txt}</div><div class="meta"><b>${esc(l.dev)}</b><span>${esc(l.place)}</span></div></div>`;
  }).join("") || `<div class="row"><div class="meta"><span>Không có bóng nào sắp hết giờ. 🎉</span></div></div>`;
}

function tick(){
  const n = new Date();
  $("clk").textContent = `${pad(n.getHours())}:${pad(n.getMinutes())}:${pad(n.getSeconds())}`;
  $("dte").textContent = `${DOW[n.getDay()]}, ${pad(n.getDate())}/${pad(n.getMonth()+1)}/${n.getFullYear()}`;
}

function render(d){
  $("yr").textContent = d.year;
  const k = d.kpi || {};
  const pct = k.used_pct == null ? "–" : (k.used_pct + "%");
  const pctState = k.state === 'over' ? 'crit' : (k.state === 'warn' ? 'warn' : (k.state === 'ok' ? 'ok' : ''));
  const commit = k.max_cancelled == null ? "chưa nhập cam kết" : ("cam kết ≤ " + k.max_cancelled + "/năm");
  const kpis = [
    {ic:"🖥️", lab:"Tổng thiết bị", val:(k.total_devices||0).toLocaleString('vi-VN'), sub:(d.sites||[]).length + " rạp", cls:""},
    {ic:"⚠️", lab:"Sự cố tháng này", val:k.incidents_month||0, sub:(k.open_incidents||0)+" đang mở", cls:(k.open_incidents>0?"crit":"")},
    {ic:"📅", lab:"Sự cố năm nay", val:k.incidents_year||0, sub:String(d.year), cls:""},
    {ic:"🎬", lab:"Suất hủy tháng này", val:k.cancels_month||0, sub:"năm: "+(k.cancels_year||0)+" suất", cls:(k.cancels_month>0?"serious":"")},
    {ic:"🎯", lab:"% hủy / cam kết", val:pct, sub:commit, cls:pctState},
    {ic:"📜", lab:"Cert ≤ 6 tháng", val:k.certs_6m||0, sub:(k.certs_expired||0)+" đã hết hạn", cls:(k.certs_expired>0?"crit":(k.certs_6m>0?"serious":""))},
  ];
  $("kpis").innerHTML = kpis.map(t => `<div class="kpi ${t.cls}"><div class="ic">${t.ic}</div>
    <div class="lab">${t.lab}</div><div class="val num">${esc(t.val)}</div><div class="sub">${esc(t.sub)}</div></div>`).join("");

  // device types (donut)
  renderDeviceTypes(d.device_types);
  renderLightSources(d.light_sources);
  renderLamps(d.lamps);


  // certs
  $("certs").innerHTML = (d.certs||[]).map(c=>{
    const cl = certClass(c.days);
    const txt = c.days<0 ? (Math.abs(c.days)+"d quá") : (c.days+"d");
    return `<div class="row"><div class="chip ${cl}">${txt}</div><div class="meta"><b>${esc(c.dev)}</b>
      <span>${c.days<0?"ĐÃ HẾT HẠN":"còn hiệu lực"}</span></div></div>`;}).join("")
    || `<div class="row"><div class="meta"><span>Không có cert nào sắp hết hạn. 🎉</span></div></div>`;

  // monthly chart
  const mi = (d.monthly||[]).map(x=>x.incidents||0);
  const mx = Math.max(1, ...mi);
  $("chart").innerHTML = (d.monthly||[]).map((x,i)=>{
    const v = x.incidents||0, hot = v>=mx*0.95 && v>0 ? " hot":"";
    return `<div class="col"><span class="n num">${v}</span>
      <div class="v${hot}" style="height:${Math.round(v/mx*100)}%"></div><span class="m">${MON[i]}</span></div>`;}).join("");
  $("ystat").innerHTML = `
    <div class="s"><b class="num">${k.incidents_year||0}</b><small>sự cố cả năm</small></div>
    <div class="s"><b class="num" style="color:var(--serious)">${k.cancels_year||0}</b><small>suất hủy cả năm</small></div>
    <div class="s"><b class="num" style="color:var(--ok)">${pct}</b><small>đã dùng / cam kết</small></div>`;

  // hay hỏng: theo part (maintenance type) + theo model
  renderBars("fails", d.fail_parts);
  renderBars("failm", d.fail_models);

  // spare
  const sp = d.spare||{};
  $("spareTag").textContent = sp.source === 'budget' ? 'budget app' : 'components';
  $("spare").innerHTML = `<div class="big"><div class="si">📦</div><b class="num">${(sp.items||0).toLocaleString('vi-VN')}</b><small>món vật tư</small></div>
    <div class="big val"><div class="si">💰</div><b class="num">${vnd(sp.value)}</b><small>tổng giá trị tồn</small></div>`;


  // feed
  const feed = (d.feed||[]);
  const one = feed.map(f=>`<span class="it"><b>${esc(f.t)}</b> · <span class="c">${esc(f.c)}</span> — <span class="d">${esc(f.d)}</span> · <span class="s-${f.s}">${f.s==="open"?"ĐANG MỞ":"XONG"}</span></span>`).join("");
  $("feed").innerHTML = feed.length ? (one+one) : `<span class="it"><span class="d">Chưa có sự cố gần đây.</span></span>`;

  // health
  const openTotal = k.open_incidents||0;
  const worst = openTotal===0 ? "ok" : (sites.some(s=>s.st==="crit")?"crit":sites.some(s=>s.st==="serious")?"serious":"warn");
  const map = {ok:["var(--ok)","var(--ok-bg)","HỆ THỐNG ỔN ĐỊNH"],warn:["var(--warn)","var(--warn-bg)","CÓ CẢNH BÁO"],
    serious:["var(--serious)","var(--serious-bg)","CẦN CHÚ Ý"],crit:["var(--crit)","var(--crit-bg)",openTotal+" SỰ CỐ ĐANG MỞ"]};
  const [col,bg,label] = map[worst];
  const h = $("health");
  h.style.borderColor=col; h.style.background=bg; h.querySelector(".pulse").style.background=col;
  $("healthText").textContent=label; $("healthText").style.color=col;

  $("src").textContent = "Snipe-IT · " + (sp.source==='budget'?'budget app':'nội bộ');
  $("upd").textContent = d.updated_at || "—";
}

let cd = 60, lastOk = 0;
async function refresh(){
  try {
    const r = await fetch(window.WALL_ENDPOINT, {headers:{Accept:'application/json'}, credentials:'same-origin', cache:'no-store'});
    if (!r.ok) throw new Error('HTTP '+r.status);
    const d = await r.json();
    render(d);
    lastOk = Date.now();
    $("stamp").classList.remove('stale');
  } catch (e) {
    $("stamp").classList.add('stale');
    if (!lastOk) { $("healthText").textContent = "KHÔNG TẢI ĐƯỢC DỮ LIỆU"; }
  }
}

tick(); setInterval(tick, 1000);
refresh();
setInterval(() => { cd--; if (cd<=0){ cd=60; refresh(); } $("cd").textContent = cd; }, 1000);
</script>
@endverbatim
</body>
</html>
