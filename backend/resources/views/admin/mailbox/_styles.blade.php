<style>
  .mail-layout{display:grid;grid-template-columns:200px minmax(0,1fr);gap:16px;align-items:start}
  .mail-folders{display:grid;gap:4px;position:sticky;top:82px}
  .mail-compose{margin-bottom:10px}
  .mail-folder{display:flex;align-items:center;justify-content:space-between;min-height:34px;padding:0 10px;border:1px solid transparent;border-radius:6px;color:#b9b4c6;font-size:10px}
  .mail-folder:hover,.mail-folder.active{border-color:rgba(193,174,255,.14);color:#ece7f7;background:rgba(184,158,255,.07)}
  .mail-count{min-width:20px;padding:2px 6px;border-radius:999px;color:#15111e;background:#c4b1ff;font-family:var(--mono);font-size:8px;font-weight:700;text-align:center}
  .mail-list{width:100%;border-collapse:collapse}
  .mail-list td{padding:10px 9px;border-bottom:1px solid rgba(255,255,255,.06);color:#bfbacb;font-size:10px;vertical-align:top}
  .mail-list tr:hover td{background:rgba(180,153,255,.04)}
  .mail-list a{display:block;color:inherit}
  .mail-list .unread td{color:#f2effa;font-weight:600}
  .mail-list .mail-dot{width:8px;padding-right:0}
  .mail-list .unread .mail-dot::before{display:block;width:7px;height:7px;margin-top:4px;border-radius:50%;background:#b69bff;content:""}
  .mail-from{width:24%;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .mail-date{width:110px;color:#858294!important;font-family:var(--mono);font-size:8px!important;text-align:right;white-space:nowrap}
  .mail-subject small{display:inline;color:#7e7b8d;font-weight:400}
  .mail-head h1{margin:0 0 12px;font-size:20px;font-weight:600;letter-spacing:-.04em;word-break:break-word}
  .mail-meta{display:grid;gap:4px;color:#a6a2b3;font-size:10px;line-height:1.6;word-break:break-word}
  .mail-meta strong{color:#e3dfee;font-weight:550}
  .mail-actions{display:flex;flex-wrap:wrap;gap:7px;margin:16px 0}
  .mail-actions form{margin:0}
  .mail-frame{display:block;width:100%;height:70vh;min-height:360px;border:1px solid var(--line);border-radius:8px;background:#fff;resize:vertical}
  .mail-text{margin:0;padding:16px;border:1px solid var(--line);border-radius:8px;color:#dcd8e6;background:#0d0e18;font:11px/1.7 var(--sans);white-space:pre-wrap;word-break:break-word}
  .mail-attachments{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
  .mail-attachment{display:inline-flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--line);border-radius:6px;color:#d9d4e6;font-size:9px}
  .mail-attachment small{color:#858294}
  .mail-images{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;padding:9px 12px;border:1px solid rgba(240,206,140,.18);border-radius:7px;color:#e8cf9b;background:rgba(176,138,62,.08);font-size:9px}
  @media(max-width:800px){.mail-layout{grid-template-columns:1fr}.mail-folders{position:static;grid-template-columns:repeat(auto-fill,minmax(130px,1fr))}.mail-compose{grid-column:1/-1}.mail-date{width:auto}}
</style>
