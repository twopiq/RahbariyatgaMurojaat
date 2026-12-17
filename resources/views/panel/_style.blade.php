<style>
:root{--ink:#1a1b1e;--muted:#565c65;--line:#d6d9dc;--bg:#f2f3f3;--sun:#e8eaeb;--ok:#15803d;--bad:#8f1d12;--warn:#6b4700}
body.mod{--ac:#0f4c81;--ac2:#0a3a64;--soft:#dce8f4}
body.adm{--ac:#4f46b8;--ac2:#3a3390;--soft:#e6e4f7}
*{box-sizing:border-box}
body{margin:0;font:14px/20px "IBM Plex Sans",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:var(--ink);background:var(--bg)}
a{color:var(--ac2)}
button,input,select,textarea{font:inherit;color:inherit}
h1,h2,h3,.bt{font-family:"IBM Plex Sans Condensed","IBM Plex Sans",sans-serif;font-weight:600}
h1{font-size:22px;line-height:28px;margin:0}
h2{font-size:16px;line-height:22px;margin:0 0 10px}
h3{font-size:15px;margin:0 0 8px}
.shell{display:flex;flex-wrap:wrap;min-height:100vh}
.side{flex:0 0 232px;background:#fff;border-right:1px solid var(--line);padding:16px 12px;display:flex;flex-direction:column;gap:2px;position:sticky;top:0;height:100vh;align-self:flex-start}
.brand{display:flex;align-items:center;gap:10px;padding:2px 10px 12px}
.logo{width:32px;height:32px;border-radius:8px;background:var(--ac);color:#fff;display:flex;align-items:center;justify-content:center;font:600 18px "IBM Plex Sans Condensed",sans-serif}
.bt{font-size:16px;line-height:18px}.bs{font-size:12px;color:var(--muted)}
.lbl{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);padding:14px 10px 6px;font-weight:500}
.nav{display:flex;align-items:center;gap:10px;height:36px;padding:0 10px;border-radius:6px;text-decoration:none;font-weight:500;color:var(--muted);background:none;border:0;width:100%;cursor:pointer;text-align:left}
.nav:hover{background:var(--bg)}
.nav.on{background:var(--soft);color:var(--ac2)}
.grow{flex:1}
.main{flex:999 1 560px;min-width:0;display:flex;flex-direction:column}
.top{display:flex;flex-wrap:wrap;align-items:center;gap:12px;min-height:56px;padding:8px 24px;background:#fff;border-bottom:1px solid var(--line)}
.who{display:flex;align-items:center;gap:10px}
.av{width:32px;height:32px;border-radius:50%;background:var(--soft);color:var(--ac2);display:flex;align-items:center;justify-content:center;font-weight:600;font-size:12px}
.wn{font-weight:500;line-height:16px}.wr{font-size:12px;color:var(--muted);line-height:16px}
.wrap{padding:20px 24px 50px;max-width:1280px;width:100%}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:16px;margin-bottom:14px}
.card.flush{padding:0;overflow:hidden}
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:10px 12px;border-bottom:1px solid var(--line);vertical-align:top}
th{font-size:11px;font-weight:500;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);white-space:nowrap}
tr:last-child td{border-bottom:0}
tbody tr:hover td,table tr:hover td{background:#f7f8f8}
td a{text-decoration:none}
.badge{display:inline-flex;align-items:center;gap:6px;height:22px;padding:0 9px;border-radius:999px;font-size:12px;font-weight:500;white-space:nowrap;background:var(--sun);color:#3f4247}
.badge::before{content:"";width:6px;height:6px;border-radius:50%;background:#6b6e75}
.badge.new{background:#fde4e1;color:#8f1d12}.badge.new::before{background:#d92d20}
.badge.accepted{background:#fdf0c9;color:#6b4700}.badge.accepted::before{background:#9a6700}
.badge.in_progress{background:#fde6d3;color:#8a3a07}.badge.in_progress::before{background:#c2410c}
.badge.answered{background:#dce8f4;color:#0a3a64}.badge.answered::before{background:#0f4c81}
.badge.closed{background:#e5e7e8;color:#3f4247}
.badge.on{background:#dcfce7;color:#14532d}.badge.on::before{background:#15803d}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.tabs a{display:inline-flex;align-items:center;height:30px;padding:0 12px;border-radius:999px;font-weight:500;border:1px solid var(--line);background:#fff;color:var(--ink);text-decoration:none}
.tabs a.on{background:var(--soft);border-color:var(--ac);color:var(--ac2)}
.filters{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
input[type=text],input[type=email],input[type=password],input[type=date],input[type=number],select,textarea{border:1px solid #8a8f96;border-radius:6px;background:#fff;padding:0 12px;height:38px}
.filters input,.filters select{height:36px;border-color:var(--line)}
.filters input[type=text]{width:260px}
input[type=text],input[type=email],input[type=password],textarea{width:100%}
textarea{height:auto;min-height:110px;padding:9px 12px;resize:vertical}
input:focus,select:focus,textarea:focus{outline:2px solid var(--ac);outline-offset:-1px;border-color:var(--ac)}
label{font-size:13px;font-weight:500}
.btn{display:inline-flex;align-items:center;justify-content:center;height:36px;padding:0 16px;border-radius:6px;border:0;background:var(--ac);color:#fff;font-weight:600;font-size:13px;cursor:pointer;text-decoration:none}
.btn:hover{background:var(--ac2)}
.btn.gray{background:#fff;color:var(--ink);border:1px solid #8a8f96}.btn.gray:hover{background:var(--bg)}
.btn.green{background:var(--ok)}.btn.red{background:#fff;color:var(--bad);border:1px solid var(--line)}.btn.red:hover{background:#fde4e1}
.flash{background:#dcfce7;border:1px solid #bbf7d0;color:#14532d;border-radius:6px;padding:9px 12px;margin-bottom:12px}
.err{background:#fde4e1;border:1px solid #f6c3bd;color:var(--bad);border-radius:6px;padding:9px 12px;margin-bottom:12px}
.warn{background:#fdf0c9;border:1px solid #f1dc9a;color:var(--warn);border-radius:6px;padding:9px 12px;margin-bottom:12px}
.msgs{display:flex;flex-direction:column;gap:10px}
.msg{max-width:78%;background:var(--sun);border-radius:10px;padding:10px 14px;white-space:pre-wrap;word-break:break-word;align-self:flex-start}
.msg.leader{background:var(--soft);align-self:flex-end}
.msg small{display:block;color:var(--muted);font-size:12px;margin-bottom:2px}
.msg.plain{max-width:none;align-self:stretch;background:#fff;border:1px solid var(--line)}
.file{display:inline-flex;align-items:center;gap:6px;margin-top:6px;background:#fff;border:1px solid var(--line);border-radius:6px;padding:4px 10px;font-size:13px}
.meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}
.meta small{display:block;color:var(--muted);font-size:12px}
.row{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}
.muted{color:var(--muted)}
.masked{letter-spacing:.1em;color:var(--muted)}
.pager{margin-top:12px}
.internal{border-style:dashed;background:transparent}
@media(max-width:820px){.side{position:static;height:auto;flex:1 1 100%;flex-direction:row;flex-wrap:wrap;align-items:center;padding:8px 12px}.brand{padding:0 8px 0 0}.lbl{display:none}.nav{width:auto}.grow{display:none}.top,.wrap{padding-left:14px;padding-right:14px}.msg{max-width:94%}}
</style>
