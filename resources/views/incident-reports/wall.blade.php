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
    font-family:"Segoe UI",system-ui,-apple-system,Roboto,Arial,sans-serif;
    height:100vh;overflow:hidden;font-variant-numeric:tabular-nums;letter-spacing:.2px}
  .wall{height:100vh;display:grid;grid-template-rows:auto auto 1fr auto;gap:.7rem;padding:.8rem 1.1rem}
  .num{font-variant-numeric:tabular-nums lining-nums}
  ::-webkit-scrollbar{width:.5rem} ::-webkit-scrollbar-thumb{background:var(--line);border-radius:.3rem}

  .hdr{display:flex;align-items:center;gap:1.2rem;border-bottom:2px solid var(--line);padding-bottom:.55rem}
  .brand{display:flex;align-items:center;gap:.7rem;font-weight:800;font-size:1.8rem;letter-spacing:.5px}
  .brand .dot{width:1.4rem;height:1.4rem;border-radius:50%;background:var(--brand);box-shadow:0 0 1.1rem var(--brand)}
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

  .spare{display:flex;align-items:center;gap:1rem;padding:.3rem .3rem .5rem}
  .spare .big{text-align:center;flex:1}
  .spare .big b{display:block;font-size:2.4rem;font-weight:800;color:var(--brand)}
  .spare .big small{color:var(--muted);font-size:.85rem}
  .spare .big.val b{font-size:1.7rem}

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
    <div class="brand"><span class="dot"></span>GALAXY CINEMA<small>Báo cáo tình trạng thiết bị</small></div>
    <div class="spacer"></div>
    <div class="health" id="health"><span class="pulse"></span><span id="healthText">ĐANG TẢI…</span></div>
    <div class="clock"><div class="time num" id="clk">--:--:--</div><div class="date" id="dte">—</div></div>
  </header>

  <section class="kpis" id="kpis"></section>

  <section class="main">
    <div class="panel hero"><h2>🖥️ Thiết bị theo loại <span class="tag">theo category · model</span></h2>
      <div class="body herobody" id="dtypes"></div></div>
    <div class="panel split">
      <section><h3>💡 Nguồn sáng máy chiếu <span class="tag" id="lsTag"></span></h3><div class="body" id="lightsrc"></div></section>
      <section><h3>🔆 Bóng đèn sắp thay <span class="tag">theo giờ</span></h3><div class="body" id="lamps"></div></section>
    </div>
    <div class="panel"><h2>📜 Cert sắp hết hạn <span class="tag">theo hạn</span></h2><div class="body" id="certs"></div></div>
    <div class="panel"><h2>📈 Sự cố &amp; suất hủy theo tháng <span class="tag" id="yr"></span></h2>
      <div class="body"><div class="chart" id="chart"></div><div class="ystat" id="ystat"></div></div></div>
    <div class="panel split splitc">
      <section><h3>🔧 Part hay hỏng <span class="tag">loại bảo trì · 90 ngày</span></h3><div class="body" id="fails"></div></section>
      <section><h3>🖥️ Model hay hỏng <span class="tag">90 ngày</span></h3><div class="body" id="failm"></div></section>
    </div>
    <div class="panel"><h2>📦 Kho spare part <span class="tag" id="spareTag"></span></h2>
      <div class="body"><div class="spare" id="spare"></div></div></div>
    <div class="panel"><h2>🏢 Trạng thái theo rạp <span class="tag" id="siteTag"></span></h2><div class="body"><div class="sites" id="sites"></div></div></div>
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
    {ic:"📜", lab:"Cert ≤ 30 ngày", val:k.certs_le30||0, sub:(k.certs_expired||0)+" đã hết hạn", cls:(k.certs_expired>0?"crit":(k.certs_le30>0?"serious":""))},
  ];
  $("kpis").innerHTML = kpis.map(t => `<div class="kpi ${t.cls}"><div class="ic">${t.ic}</div>
    <div class="lab">${t.lab}</div><div class="val num">${esc(t.val)}</div><div class="sub">${esc(t.sub)}</div></div>`).join("");

  // device types (donut)
  renderDeviceTypes(d.device_types);
  renderLightSources(d.light_sources);
  renderLamps(d.lamps);

  // sites
  const sites = (d.sites||[]).slice().sort((a,b)=>stOrder[a.st]-stOrder[b.st]||b.open-a.open);
  $("siteTag").textContent = sites.length + " rạp";
  $("sites").innerHTML = sites.map(s=>`<div class="site ${s.st}">
    <div><div class="nm">${esc(s.nm)}</div><div class="mt">${s.dev} thiết bị</div></div>
    <div class="st"><b class="num">${s.open}</b><small>sự cố mở</small></div></div>`).join("")
    || `<div class="row"><div class="meta"><span>Không có dữ liệu rạp.</span></div></div>`;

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
  $("spare").innerHTML = `<div class="big"><b class="num">${(sp.items||0).toLocaleString('vi-VN')}</b><small>món vật tư</small></div>
    <div class="big val"><b class="num">${vnd(sp.value)}</b><small>tổng giá trị tồn</small></div>`;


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
