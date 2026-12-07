(() => {
'use strict';
const API='../api/coach/'; const $=id=>document.getElementById(id); let data=null, scheduleEvents=[], csrf=document.querySelector('meta[name="csrf-token"]').content, toastTimer=null; let recommendationData={pending:[],published:[]}; const editingPublishedRecommendations=new Set();
const titles={overview:'Overview',clients:'My clients',directory:'Client directory','ai-summaries':'AI summaries & alerts',reports:'Weekly & monthly reports',plans:'Training plans',recommendations:'Recommendations',requests:'Client requests',notes:'Coach notes',schedule:'Schedule'};
function esc(v){return String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function n(v,d=0){if(v===null||v===undefined||v==='')return '—';return Number(v).toLocaleString(undefined,{maximumFractionDigits:d});}
function fmtDate(v){if(!v)return '—';const d=new Date(String(v).replace(' ','T'));return Number.isNaN(d.getTime())?esc(v):d.toLocaleDateString(undefined,{month:'short',day:'numeric',year:'numeric'});}
function showToast(msg){$('toast').textContent=msg;$('toast').classList.add('show');clearTimeout(toastTimer);toastTimer=setTimeout(()=>$('toast').classList.remove('show'),3500);}
function setStatus(id,msg,error=false){const el=$(id);el.textContent=msg;el.classList.toggle('error',error);}
function section(name){document.querySelectorAll('.page-section').forEach(s=>s.classList.toggle('active',s.id===`section-${name}`));document.querySelectorAll('.nav-item').forEach(a=>a.classList.toggle('active',a.dataset.section===name));$('pageTitle').textContent=titles[name]||'Overview';$('sidebar').classList.remove('open');window.scrollTo({top:0,behavior:'smooth'});if(name==='directory')loadDirectory();if(name==='plans')renderPlans();if(name==='requests')renderRequests();if(name==='recommendations')loadRecommendations();if(name==='ai-summaries'){fillCoachAiSummaryClients();loadCoachAiSummaryHistory();}if(name==='reports'){fillCoachPeriodicReportClients();loadPeriodicReportHistory();}if(name==='notes'){fillAssignedClientSelects();loadCoachNotes();}if(name==='schedule'){fillAssignedClientSelects();loadCoachSchedule();}}
// Use delegated navigation so dynamically rendered/focused sidebar items always trigger
// the section loader (including the Client Directory API request).
document.addEventListener('click',e=>{
  const nav=e.target.closest('.nav-item[data-section]');
  if(nav){e.preventDefault();section(nav.dataset.section);}
});
document.querySelectorAll('[data-goto]').forEach(b=>b.addEventListener('click',()=>section(b.dataset.goto)));$('mobileNav').addEventListener('click',()=>$('sidebar').classList.toggle('open'));
async function request(url,opts={}){const r=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json',...(opts.headers||{})},...opts});const d=await r.json().catch(()=>null);if(r.status===401){window.location.href='../index.html?login=1';throw new Error('Please sign in again.');}if(r.status===403){if(d&&d.verificationStatus&&d.verificationStatus!=='verified'){window.location.href='status.php';}throw new Error((d&&d.message)||'This action is not allowed.');}if(!d||typeof d.ok!=='boolean')throw new Error('Unexpected server response. Check Apache/PHP logs.');if(!r.ok||!d.ok)throw new Error(d.message||'The request could not be completed.');return d;}
async function load(){ $('globalError').classList.add('hidden');try{data=await request(`${API}dashboard.php`);csrf=data.csrfToken||csrf;renderAll();await loadRecommendations();}catch(e){$('globalError').textContent=e.message||'Could not load coach data.';$('globalError').classList.remove('hidden');}}
function renderAll(){const c=data.coach||{};const name=c.fullName||'Coach';$('coachName').textContent=name;$('welcomeName').textContent=name.trim().split(/\s+/)[0];$('avatar').textContent=name.trim().charAt(0).toUpperCase()||'C';const s=data.stats||{};$('statClients').textContent=n(s.active_clients);$('statPlans').textContent=n(s.active_plans);$('statWorkouts').textContent=n(s.client_workouts_30d);$('statRequests').textContent=n(s.pending_requests);renderClients();renderPlans();renderRequests();fillClientOptions();fillCoachAiSummaryClients();fillCoachPeriodicReportClients();}
let directoryData=[];
async function loadDirectory(){
  const root=$('directoryGrid');if(!root)return;
  root.innerHTML='<div class="panel empty">Loading client directory…</div>';
  try{const result=await request(`${API}client_directory.php`);directoryData=Array.isArray(result.clients)?result.clients:[];renderDirectory();}
  catch(err){root.innerHTML=`<div class="panel global-error">${esc(err.message||'Could not load client directory.')}</div>`;}
}
function renderDirectory(){
  const root=$('directoryGrid');if(!root)return;
  const q=($('directorySearch')?.value||'').trim().toLowerCase();
  const items=directoryData.filter(c=>`${c.full_name||''} ${c.email||''} ${c.fitness_goal||''}`.toLowerCase().includes(q));
  if(!items.length){root.innerHTML='<article class="panel empty">No active fitness clients match your search.</article>';return;}
  root.innerHTML=items.map(c=>{
    const state=c.assignment_status||'none';
    const status=state==='active'?'<span class="tag">Your active client</span>':state==='pending'?'<span class="tag pending">Request pending</span>':'<span class="tag">Not assigned</span>';
    const action=state==='active'?'<span class="subtle">Detailed access available in My clients</span>':state==='pending'?'<span class="subtle">Awaiting administrator approval</span>':`<button type="button" class="btn" data-directory-request="${esc(c.email)}">Request assignment</button>`;
    return `<article class="client-card"><div class="client-head"><div><div class="client-name">${esc(c.full_name)}</div><div class="client-email">${esc(c.email)}</div></div>${status}</div><span class="client-goal">${esc(c.fitness_goal||'Fitness goal not set')}</span><div class="client-metrics"><div class="client-metric"><span>Activity level</span><strong>${esc(({sedentary:'Sedentary',lightly_active:'Lightly active',moderately_active:'Moderately active',very_active:'Very active',extremely_active:'Extremely active'})[c.activity_level]||'Not set')}</strong></div><div class="client-metric"><span>Profile</span><strong>Basic information only</strong></div></div><div class="card-actions">${action}</div></article>`;
  }).join('');
}
function renderOverviewClients(){const el=$('overviewClients'),items=(data?.clients||[]).slice(0,6);if(!items.length){el.innerHTML='<tr><td colspan="5" class="empty">No active clients assigned yet. Request a client assignment and wait for an administrator to approve it.</td></tr>';return;}el.innerHTML=items.map(c=>`<tr><td><div class="name">${esc(c.full_name)}</div><div class="subtle">${esc(c.email)}</div></td><td>${esc(c.fitness_goal||'Goal not set')}</td><td>${c.latest_weight_kg===null?'—':`${n(c.latest_weight_kg,1)} kg`}</td><td>${n(c.workouts_last_30_days)}</td><td><button class="btn" data-client-detail="${Number(c.client_id)}">View client</button></td></tr>`).join('');}
function renderClients(){renderOverviewClients();const el=$('clientsGrid');const items=data?.clients||[];if(!items.length){el.innerHTML='<article class="panel empty">No active clients have been assigned to you yet. Use Client requests to submit a request by the client’s FitWell email. The admin must approve it before their records are visible.</article>';return;}const q=($('clientSearch')?.value||'').trim().toLowerCase();const filtered=items.filter(c=>`${c.full_name} ${c.email} ${c.fitness_goal||''}`.toLowerCase().includes(q));if(!filtered.length){el.innerHTML='<article class="panel empty">No clients match your search.</article>';return;}el.innerHTML=filtered.map(c=>`<article class="client-card"><div class="client-head"><div><div class="client-name">${esc(c.full_name)}</div><div class="client-email">${esc(c.email)}</div></div><span class="tag">Active</span></div><span class="client-goal">${esc(c.fitness_goal||'Fitness goal not set')}</span><div class="client-metrics"><div class="client-metric"><span>Latest weight</span><strong>${c.latest_weight_kg===null?'—':`${n(c.latest_weight_kg,1)} kg`}</strong><span>${esc(fmtDate(c.latest_progress_date))}</span></div><div class="client-metric"><span>Workouts / 30 days</span><strong>${n(c.workouts_last_30_days)}</strong><span>${esc(({sedentary:'Sedentary',lightly_active:'Lightly active',moderately_active:'Moderately active',very_active:'Very active',extremely_active:'Extremely active'})[c.activity_level]||'Activity not set')}</span></div></div><div class="card-actions"><button class="btn btn-primary" data-client-detail="${Number(c.client_id)}">View progress</button><button class="btn" data-plan-for="${Number(c.client_id)}">Create plan</button></div></article>`).join('');}
function renderPlans(){const el=$('plansList'),overview=$('overviewPlans'),items=data?.plans||[];if(!items.length){const empty='<div class="empty">No training plans saved yet. Choose an active assigned client to create your first plan.</div>';el.innerHTML=empty;overview.innerHTML=empty;return;}const markup=items.map(p=>{const status=String(p.status||'draft');return `<article class="plan-item"><div class="plan-item-head"><div><h3>${esc(p.title)}</h3><p>Client: ${esc(p.client_name)} · ${esc(p.goal)}</p><p>${esc(fmtDate(p.start_date))}${p.end_date?` — ${esc(fmtDate(p.end_date))}`:''}</p></div><span class="tag ${esc(status)}">${esc(status[0].toUpperCase()+status.slice(1))}</span></div><div class="plan-details">${esc(p.plan_details)}</div><div class="plan-actions"><label class="subtle" for="planStatus-${Number(p.id)}">Status</label><select id="planStatus-${Number(p.id)}" data-plan-status-select="${Number(p.id)}"><option value="draft" ${status==='draft'?'selected':''}>Draft</option><option value="active" ${status==='active'?'selected':''}>Active</option><option value="completed" ${status==='completed'?'selected':''}>Completed</option><option value="archived" ${status==='archived'?'selected':''}>Archived</option></select><button class="btn" data-save-plan-status="${Number(p.id)}">Update</button></div></article>`;}).join('');el.innerHTML=markup;overview.innerHTML=items.slice(0,3).map(p=>`<article class="plan-item"><div class="plan-item-head"><div><h3>${esc(p.title)}</h3><p>Client: ${esc(p.client_name)} · ${esc(p.goal)}</p><p>${esc(fmtDate(p.start_date))}${p.end_date?` — ${esc(fmtDate(p.end_date))}`:''}</p></div><span class="tag ${esc(p.status)}">${esc(p.status)}</span></div><p class="plan-details">${esc(String(p.plan_details||'').slice(0,180))}${String(p.plan_details||'').length>180?'…':''}</p></article>`).join('');}
function renderRequests(){const el=$('requestsList'),items=data?.clientRequests||[];if(!items.length){el.innerHTML='<div class="empty">No client assignment requests yet.</div>';return;}el.innerHTML=items.map(r=>{const st=String(r.status||'pending');const label=st==='active'?'Approved / Active':st==='inactive'?'Inactive / Rejected':'Pending review';return `<article class="request-item"><strong>${esc(r.full_name)}</strong><p>${esc(r.email)} · Requested ${esc(fmtDate(r.assigned_at))}</p><span class="tag ${st}">${esc(label)}</span></article>`;}).join('');}
function fillClientOptions(){const select=$('planClient'),current=select.value,items=data?.clients||[];select.innerHTML='<option value="">Choose an active client</option>'+items.map(c=>`<option value="${Number(c.client_id)}">${esc(c.full_name)} — ${esc(c.email)}</option>`).join('');if(items.some(c=>String(c.client_id)===current))select.value=current;}
function fillCoachAiSummaryClients(){
  const select=$('coachAiSummaryClient');if(!select)return;
  const current=select.value,items=data?.clients||[];
  select.innerHTML='<option value="">Choose an active client</option>'+items.map(c=>`<option value="${Number(c.client_id)}">${esc(c.full_name)} — ${esc(c.email)}</option>`).join('');
  if(items.some(c=>String(c.client_id)===current))select.value=current;
}
function summaryList(title,items){
  const safe=Array.isArray(items)?items.filter(Boolean):[];
  return `<section class="coach-ai-report-block"><h3>${esc(title)}</h3>${safe.length?`<ul>${safe.map(v=>`<li>${esc(v)}</li>`).join('')}</ul>`:'<div class="coach-ai-empty-list">No additional items recorded.</div>'}</section>`;
}
function renderCoachAiSummaryReport(report){
  const root=$('coachAiSummaryResult');if(!root)return;
  const summary=report?.summary||{},alerts=Array.isArray(report?.alerts)?report.alerts:[],metrics=report?.metrics||{};
  const workouts=metrics.workouts_last_30_days||{},progress=metrics.progress_last_120_days||{},exercise=metrics.exercise_performance_last_60_days||{},nutrition=metrics.nutrition_last_14_days||{},hydration=metrics.hydration_last_14_days||{};
  const metricCards=[
    ['Workout days · 30d',n(workouts.workout_days)],
    ['Exercise entries · 60d',n(exercise.entries)],
    ['Latest weight',progress.latest_weight_kg===null||progress.latest_weight_kg===undefined?'—':`${n(progress.latest_weight_kg,1)} kg`],
    ['Nutrition days · 14d',n(nutrition.logged_days)],
    ['Hydration days · 14d',n(hydration.logged_days)],
    ['Progress records · 120d',n(progress.records)]
  ];
  const alertMarkup=alerts.length?alerts.map(a=>`<article class="coach-ai-alert ${a.priority==='info'?'info':''}"><strong>${esc(a.title||'Coach follow-up')} · ${esc(a.priority||'review')}</strong><p>${esc(a.message||'Review the available records with the client.')}</p></article>`).join(''):'<div class="coach-ai-empty-list">No record-coverage alerts were generated for this report.</div>';
  root.innerHTML=`<article class="coach-ai-report">
    <div class="coach-ai-report-head"><div><div class="eyebrow green">SAVED COACH AI REVIEW</div><h2>${esc(report.client_name||'Client')} · Client summary</h2></div><div class="coach-ai-report-date"><time>Generated ${esc(fmtDate(report.created_at))}<br>Authorization confirmed ${esc(fmtDate(report.authorization_confirmed_at||report.created_at))}</time><button type="button" class="btn periodic-report-export" data-export-periodic-report>Print / Save PDF</button></div></div>
    <p class="coach-ai-summary-text">${esc(summary.overall_summary||'No overall summary was returned.')}</p>
    <div class="coach-ai-metrics">${metricCards.map(([label,value])=>`<div class="coach-ai-metric"><span>${esc(label)}</span><strong>${esc(value)}</strong></div>`).join('')}</div>
    <div class="coach-ai-report-block"><h3>Locally generated record alerts (${alerts.length})</h3><div class="coach-ai-alerts">${alertMarkup}</div></div>
    <div class="coach-ai-report-columns">
      ${summaryList('Positive signals',summary.positive_signals)}
      ${summaryList('Areas to review',summary.areas_to_review)}
      ${summaryList('Suggested coach actions',summary.coach_actions)}
      ${summaryList('Conversation prompts',summary.client_conversation_prompts)}
      ${summaryList('Data limitations',summary.data_limitations)}
    </div>
    <p class="subtle">AI output is advisory. Confirm context with the client and use your professional judgement. This report does not change any plan or log.</p>
  </article>`;
}
function renderCoachAiSummaryHistory(reports){
  const root=$('coachAiSummaryHistory');if(!root)return;
  if(!Array.isArray(reports)||!reports.length){root.innerHTML='<div class="empty">No saved coach summaries yet. Generate a report for an active assigned client.</div>';return;}
  root.innerHTML=reports.map(r=>`<article class="coach-ai-history-item"><div><strong>${esc(r.client_name||'Client')} · ${esc(r.summary?.overall_summary||'AI client summary')}</strong><p>${esc(r.alerts?.length||0)} record alert(s) · Saved for coach review</p></div><time>${esc(fmtDate(r.created_at))}</time></article>`).join('');
}
async function loadCoachAiSummaryHistory(){
  const root=$('coachAiSummaryHistory');if(!root)return;
  root.innerHTML='<div class="empty">Loading saved summaries…</div>';
  try{
    const clientId=$('coachAiSummaryClient')?.value||'';
    const url=clientId?`${API}ai_client_summary.php?client_id=${encodeURIComponent(clientId)}`:`${API}ai_client_summary.php`;
    const result=await request(url);
    renderCoachAiSummaryHistory(result.reports||[]);
  }catch(err){root.innerHTML=`<div class="global-error">${esc(err.message||'Could not load saved coach summaries.')}</div>`;}
}
async function generateCoachAiClientSummary(){
  const clientId=$('coachAiSummaryClient')?.value||'',consent=$('coachAiSummaryConsent')?.checked;
  const button=$('generateCoachAiSummary'),status=$('coachAiSummaryStatus');
  if(!clientId){status.textContent='Choose an active assigned client first.';status.classList.add('error');return;}
  if(!consent){status.textContent='Confirm the client authorization notice before sending a de-identified summary for AI review.';status.classList.add('error');return;}
  button.disabled=true;const old=button.textContent;button.textContent='Generating…';status.classList.remove('error');status.textContent='Collecting permitted records and preparing the AI review…';
  try{
    const result=await request(`${API}ai_client_summary.php`,{
      method:'POST',
      body:new URLSearchParams({client_id:String(clientId),consent:'1'}),
      headers:{'X-CSRF-Token':csrf}
    });
    renderCoachAiSummaryReport(result.report||{});
    status.textContent=result.message||'AI client summary generated.';
    showToast(result.message||'AI client summary generated.');
    await loadCoachAiSummaryHistory();
  }catch(err){
    status.textContent=err.message||'Could not generate the AI client summary.';status.classList.add('error');
    showToast(err.message||'Could not generate the AI client summary.');
  }finally{button.disabled=false;button.textContent=old;}
}

function fillCoachPeriodicReportClients(){
  const select=$('periodicReportClient');if(!select)return;
  const current=select.value,items=data?.clients||[];
  select.innerHTML='<option value="">Choose an active client</option>'+items.map(c=>`<option value="${Number(c.client_id)}">${esc(c.full_name)} — ${esc(c.email)}</option>`).join('');
  if(items.some(c=>String(c.client_id)===current))select.value=current;
}
function periodicMetricCards(report){
  const current=report?.metrics?.current_period?.data||{};
  const workouts=current.workouts||{},exercise=current.exercise_performance||{},progress=current.progress||{},nutrition=current.nutrition||{},hydration=current.hydration||{},checkins=current.daily_checkins||{};
  const latest=progress.latest_weight_kg===null||progress.latest_weight_kg===undefined?'—':`${n(progress.latest_weight_kg,1)} kg`;
  return [
    ['Workout days',n(workouts.workout_days)],
    ['Workout minutes',n(workouts.recorded_minutes)],
    ['Exercise entries',n(exercise.entries)],
    ['Progress records',n(progress.records)],
    ['Latest weight',latest],
    ['Nutrition days',n(nutrition.logged_days)],
    ['Hydration days',n(hydration.logged_days)],
    ['Daily check-ins',n(checkins.days)]
  ];
}
function periodicComparisonMarkup(report){
  const pairs=report?.metrics?.comparisons||{};
  const labels={workout_days:'Workout days',workout_minutes:'Workout minutes',exercise_entries:'Exercise entries',progress_records:'Progress records',nutrition_days:'Nutrition days',hydration_days:'Hydration days',checkin_days:'Check-in days'};
  return Object.entries(labels).map(([key,label])=>{
    const v=pairs[key]||{};const delta=Number(v.change||0);const sign=delta>0?'+':'';
    return `<div class="periodic-comparison-row"><span>${esc(label)}</span><strong>${n(v.current)} vs ${n(v.previous)}</strong><em>${sign}${n(delta)}</em></div>`;
  }).join('');
}
function renderPeriodicReport(report){
  const root=$('periodicReportResult');if(!root)return;
  const summary=report?.summary||{},alerts=Array.isArray(report?.alerts)?report.alerts:[];
  const cards=periodicMetricCards(report);
  const alertMarkup=alerts.length?alerts.map(a=>`<article class="coach-ai-alert ${a.priority==='info'?'info':''}"><strong>${esc(a.title||'Record coverage note')} · ${esc(a.priority||'info')}</strong><p>${esc(a.message||'Review the available records with the client.')}</p></article>`).join(''):'<div class="coach-ai-empty-list">No local record-coverage alerts were generated.</div>';
  const periodLabel=report?.period_type==='weekly'?'Weekly report':'Monthly report';
  root.innerHTML=`<article class="coach-ai-report periodic-report-card">
    <div class="coach-ai-report-head"><div><div class="eyebrow green">SAVED COACH PERIODIC REVIEW</div><h2>${esc(report.client_name||'Client')} · ${periodLabel}</h2><p class="subtle">${esc(report.period_label||'Reporting period')}: ${esc(fmtDate(report.period_start))} – ${esc(fmtDate(report.period_end))}</p></div><div class="coach-ai-report-date">Generated ${esc(fmtDate(report.created_at))}<br>Authorization confirmed ${esc(fmtDate(report.authorization_confirmed_at||report.created_at))}<br><button type="button" class="btn periodic-report-export" data-export-periodic-report>Print / Save PDF</button></div></div>
    <p class="coach-ai-summary-text">${esc(summary.overall_summary||'No overall summary was returned.')}</p>
    <div class="coach-ai-metrics">${cards.map(([label,value])=>`<div class="coach-ai-metric"><span>${esc(label)}</span><strong>${esc(value)}</strong></div>`).join('')}</div>
    <section class="periodic-comparison"><h3>Current period vs previous equal-length period</h3><div class="periodic-comparison-grid">${periodicComparisonMarkup(report)}</div><p class="subtle">Each comparison shows the current period value, previous period value, and the arithmetic difference. A difference alone does not establish why activity changed.</p></section>
    <div class="coach-ai-report-block"><h3>Locally generated record-coverage notes (${alerts.length})</h3><div class="coach-ai-alerts">${alertMarkup}</div></div>
    <div class="coach-ai-report-columns">
      ${summaryList('Highlights',summary.highlights)}
      ${summaryList('Areas to review',summary.areas_to_review)}
      ${summaryList('Suggested coach actions',summary.suggested_coach_actions)}
      ${summaryList('Client conversation prompts',summary.client_conversation_prompts)}
      ${summaryList('Data limitations',summary.data_limitations)}
    </div>
    <p class="subtle">AI output is advisory. Review the underlying records and discuss context with the client before making coaching decisions. This report does not change any plan or log.</p>
  </article>`;
}
function printPeriodicReport(){
  const card=$('periodicReportResult')?.querySelector('.periodic-report-card');
  if(!card){showToast('Generate or open a report first.');return;}
  const printWindow=window.open('','_blank','width=1000,height=800');
  if(!printWindow){showToast('Allow pop-ups for FitWell to print or save the report.');return;}
  const reportTitle=card.querySelector('h2')?.textContent||'FitWell Client Report';
  const content=card.innerHTML;
  printWindow.document.open();
  printWindow.document.write(`<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${esc(reportTitle)}</title><style>
    *{box-sizing:border-box}body{font-family:Arial,sans-serif;color:#17372d;margin:28px;line-height:1.5;font-size:12px}
    .coach-ai-report{max-width:100%;border:0;padding:0}.coach-ai-report-head{display:flex;justify-content:space-between;gap:24px;border-bottom:2px solid #0caa7a;padding-bottom:14px;margin-bottom:18px}
    h2{font-size:22px;margin:5px 0}h3{font-size:14px;margin:0 0 9px}.eyebrow{font-size:10px;letter-spacing:1.4px;color:#087c5c;font-weight:bold}
    .subtle,.coach-ai-report-date{color:#64756f;font-size:10px}.coach-ai-summary-text{font-size:14px;font-weight:600;margin:18px 0}
    .coach-ai-metrics{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:16px 0}.coach-ai-metric{border:1px solid #dce8e2;border-radius:8px;padding:10px}.coach-ai-metric span{display:block;color:#65756f;font-size:10px}.coach-ai-metric strong{font-size:16px}
    .periodic-comparison,.coach-ai-report-block,.coach-ai-report-columns>section{border:1px solid #dce8e2;border-radius:8px;padding:12px;margin:12px 0;break-inside:avoid}
    .periodic-comparison-grid,.coach-ai-report-columns{display:grid;grid-template-columns:repeat(2,1fr);gap:10px}.coach-ai-alert{border-left:3px solid #0caa7a;padding:7px 10px;margin:7px 0;background:#f4faf7}.coach-ai-alert p{margin:4px 0}
    ul{padding-left:18px;margin:6px 0}.coach-ai-report-columns h3{margin-bottom:7px}.periodic-report-export{display:none!important}
    @page{size:A4;margin:14mm}@media print{body{margin:0}.coach-ai-report{box-shadow:none}}
  </style></head><body>${content}<script>window.onload=function(){setTimeout(function(){window.focus();window.print();},250)};<\/script></body></html>`);
  printWindow.document.close();
}
let periodicReportHistoryData=[];
function renderPeriodicReportHistory(reports){
  const root=$('periodicReportHistory');if(!root)return;
  periodicReportHistoryData=Array.isArray(reports)?reports:[];
  if(!periodicReportHistoryData.length){root.innerHTML='<div class="empty">No saved weekly or monthly reports yet. Generate a report for an active assigned client.</div>';return;}
  root.innerHTML=periodicReportHistoryData.map((r,index)=>`<article class="coach-ai-history-item"><div><strong>${esc(r.client_name||'Client')} · ${r.period_type==='weekly'?'Weekly':'Monthly'} report</strong><p>${esc(r.period_label||'Reporting period')} · ${esc(fmtDate(r.period_start))} – ${esc(fmtDate(r.period_end))}<br>${esc(r.summary?.overall_summary||'Saved coach report')}</p><button type="button" class="btn periodic-report-view" data-periodic-report-index="${index}">View report</button></div><time>${esc(fmtDate(r.created_at))}</time></article>`).join('');
}
async function loadPeriodicReportHistory(){
  const root=$('periodicReportHistory');if(!root)return;
  root.innerHTML='<div class="empty">Loading saved periodic reports…</div>';
  try{
    const clientId=$('periodicReportClient')?.value||'';
    const url=clientId?`${API}periodic_reports.php?client_id=${encodeURIComponent(clientId)}`:`${API}periodic_reports.php`;
    const result=await request(url);
    renderPeriodicReportHistory(result.reports||[]);
  }catch(err){root.innerHTML=`<div class="global-error">${esc(err.message||'Could not load saved periodic reports.')}</div>`;}
}
async function generatePeriodicReport(){
  const clientId=$('periodicReportClient')?.value||'',periodType=$('periodicReportType')?.value||'weekly',consent=$('periodicReportConsent')?.checked;
  const button=$('generatePeriodicReport'),status=$('periodicReportStatus');
  if(!clientId){status.textContent='Choose an active assigned client first.';status.classList.add('error');return;}
  if(!consent){status.textContent='Confirm the client authorization notice before generating a de-identified report.';status.classList.add('error');return;}
  button.disabled=true;const old=button.textContent;button.textContent='Generating…';status.classList.remove('error');status.textContent='Collecting the reporting window and comparison data…';
  try{
    const result=await request(`${API}periodic_reports.php`,{
      method:'POST',
      body:new URLSearchParams({client_id:String(clientId),period_type:periodType,consent:'1'}),
      headers:{'X-CSRF-Token':csrf}
    });
    renderPeriodicReport(result.report||{});
    status.textContent=result.message||'Periodic report generated and saved.';
    showToast(result.message||'Periodic report generated and saved.');
    await loadPeriodicReportHistory();
  }catch(err){
    status.textContent=err.message||'Could not generate the periodic report.';status.classList.add('error');
    showToast(err.message||'Could not generate the periodic report.');
  }finally{button.disabled=false;button.textContent=old;}
}

function recommendationVisual(type){
  const key=String(type||'').toLowerCase();
  if(key.includes('nutrition')||key.includes('meal'))return {image:'nutrition.webp',label:'Nutrition guidance',alt:'Illustration of a balanced meal bowl',tone:'nutrition'};
  if(key.includes('hydration')||key.includes('water'))return {image:'hydration.webp',label:'Hydration guidance',alt:'Illustration of a water glass and reusable bottle',tone:'hydration'};
  if(key.includes('progress')||key.includes('plateau')||key.includes('prediction'))return {image:'progress.webp',label:'Progress insight',alt:'Illustration of a fitness progress chart',tone:'progress'};
  return {image:'workout.webp',label:'Workout recommendation',alt:'Illustration of a person performing a goblet squat',tone:'workout'};
}
function recommendationTypeLabel(type){return recommendationVisual(type).label;}
function recommendationExcerpt(value,limit=260){
  const text=String(value||'').trim();
  if(text.length<=limit)return {short:text,full:false};
  return {short:`${text.slice(0,limit).replace(/\s+\S*$/,'')}…`,full:true};
}
function recommendationCard(item, pending=false){
  const id=Number(item.id);
  const editing=editingPublishedRecommendations.has(id);
  const visual=recommendationVisual(item.insight_type);
  const excerpt=recommendationExcerpt(item.content);
  const editBody=editing
    ? `<div class="ai-rec-editor"><label>Title<input data-rec-title maxlength="180" value="${esc(item.title)}"></label><label>Recommendation details<textarea data-rec-content rows="10" maxlength="8000">${esc(item.content)}</textarea></label></div><div class="ai-rec-actions"><button type="button" class="btn btn-primary" data-rec-action="${pending?'update_pending':'update'}" data-rec-id="${id}">${pending?'Save draft':'Save changes'}</button><button type="button" class="btn" data-rec-cancel="${id}">Cancel</button></div>`
    : `<p class="ai-rec-content-preview">${esc(excerpt.short)}</p>${excerpt.full?`<details class="ai-rec-details"><summary>Read full AI recommendation</summary><div class="ai-rec-content-full">${esc(item.content)}</div></details>`:''}<div class="ai-rec-actions">${pending?`<button type="button" class="btn btn-primary" data-rec-approve="${id}">Approve & publish</button><button type="button" class="btn btn-danger" data-rec-reject="${id}">Reject</button><button type="button" class="btn" data-rec-edit="${id}">Edit before approval</button>`:`<button type="button" class="btn" data-rec-edit="${id}">Edit recommendation</button>`}</div>`;
  const exerciseGuides=visual.tone==='workout'&&window.FitWellExerciseDemo
    ?window.FitWellExerciseDemo.renderRecommendationGuides(item.content,`coach-${id}`):'';
  return `<article class="ai-rec-card ai-rec-visual-card ai-rec-${visual.tone}" data-rec-card="${id}">
    <div class="ai-rec-image-wrap"><img src="../assets/ai-recommendations/${visual.image}" alt="${esc(visual.alt)}" loading="lazy"><span class="ai-rec-image-note">Illustrative visual</span></div>
    <div class="ai-rec-body">
      <div class="ai-rec-meta"><span class="tag">${esc(recommendationTypeLabel(item.insight_type))}</span><span class="ai-rec-client">${esc(item.client_name)} · ${esc(item.client_email)}</span>${pending?'<span class="tag warning">Pending review</span>':'<span class="tag success">Published</span>'}</div>
      <div class="ai-rec-date">AI generated ${esc(fmtDate(item.created_at))}</div>
      ${editing?`<h3 class="ai-rec-edit-heading">${pending?'Edit before approval':'Edit published recommendation'}</h3>`:`<h3>${esc(item.title)}</h3>`}
      ${editBody}${exerciseGuides}
    </div></article>`;
}
function renderPublishedRecommendations(){
  const root=$('publishedRecommendations');
  const items=recommendationData.published||[];
  $('publishedRecommendationCount').textContent=`${items.length} published`;
  root.innerHTML=items.length?items.map(item=>recommendationCard(item,false)).join('')
    :'<div class="empty">No recommendations have been published yet. Approve a pending recommendation to make it available to the client.</div>';
}
function renderPendingRecommendations(){
  const root=$('pendingRecommendations'),items=recommendationData.pending||[];
  $('pendingRecommendationCount').textContent=`${items.length} pending`;
  root.innerHTML=items.length?items.map(item=>recommendationCard(item,true)).join('')
    :'<div class="empty">No recommendations are waiting for review. New AI recommendations will appear here.</div>';
}
function renderRecommendations(){renderPendingRecommendations();renderPublishedRecommendations();if(window.FitWellExerciseDemo)window.FitWellExerciseDemo.hydrate($('publishedRecommendations'));}
async function loadRecommendations(){
  const error=$('recommendationError');
  if(!error)return;
  error.classList.add('hidden');
  $('pendingRecommendations').innerHTML='<div class="empty">Loading pending recommendations…</div>';
  $('publishedRecommendations').innerHTML='<div class="empty">Loading published recommendations…</div>';
  try{
    const result=await request(`${API}recommendations.php`);
    recommendationData={pending:Array.isArray(result.pending)?result.pending:[],published:Array.isArray(result.published)?result.published:[]};
    renderRecommendations();
  }catch(err){
    error.textContent=err.message||'Could not load AI recommendations.';
    error.classList.remove('hidden');
    $('pendingRecommendations').innerHTML='<div class="empty">Pending recommendations could not be loaded.</div>';
    $('publishedRecommendations').innerHTML='<div class="empty">Published recommendations could not be loaded.</div>';
  }
}
async function submitRecommendationAction(button){
  const id=Number(button.dataset.recId||button.dataset.recApprove||button.dataset.recReject);
  const card=button.closest('[data-rec-card]');
  if(!id||!card)return;
  let action=button.dataset.recAction||'';
  if(button.hasAttribute('data-rec-approve'))action='approve';
  if(button.hasAttribute('data-rec-reject'))action='reject';
  const payload={recommendation_id:String(id),action};
  if(action==='update_pending'||action==='update'){
    payload.title=card.querySelector('[data-rec-title]')?.value?.trim()||'';
    payload.content=card.querySelector('[data-rec-content]')?.value?.trim()||'';
  }
  const old=button.textContent;button.disabled=true;button.textContent='Processing…';
  try{
    const result=await request(`${API}recommendations.php`,{method:'POST',body:new URLSearchParams(payload),headers:{'X-CSRF-Token':csrf}});
    editingPublishedRecommendations.delete(id);
    showToast(result.message||'Recommendation review saved.');
    await loadRecommendations();
  }catch(err){showToast(err.message||'Could not update recommendation.');button.disabled=false;button.textContent=old;}
}

async function showClient(id) {
  const modal = $('clientModal'), body = $('clientModalBody');
  modal.classList.remove('hidden');
  body.innerHTML = '<div class="empty">Loading client details…</div>';
  try {
    const d = await request(`${API}client_detail.php?client_id=${encodeURIComponent(id)}`);
    const c = d.client || {};
    $('clientModalTitle').textContent = c.full_name || 'Client details';

    const profileRows = [
      ['Email', c.email],
      ['Fitness goal', c.fitness_goal || 'Not set'],
      ['Activity level', c.activity_level || 'Not set'],
      ['Height', c.height_cm ? `${n(c.height_cm,1)} cm` : 'Not recorded'],
      ['Equipment', c.available_equipment || 'Not set'],
      ['Preferred days', c.preferred_workout_days ? `${c.preferred_workout_days} days/week` : 'Not set'],
      ['Session length', c.preferred_session_minutes ? `${c.preferred_session_minutes} min` : 'Not set']
    ];
    const makeRows = rows => rows.map(([label,value]) =>
      `<div class="detail-row"><span>${esc(label)}</span><strong>${esc(value ?? '—')}</strong></div>`
    ).join('');

    const workoutRows = (d.workouts || []).map(w =>
      `<div class="detail-row"><span>${esc(fmtDate(w.workout_date))} · ${esc(w.exercise_name)}</span><strong>${w.duration_minutes ? `${n(w.duration_minutes)} min` : esc(w.difficulty || 'Logged')}</strong></div>`
    ).join('') || '<div class="empty">No workout records yet.</div>';

    const progressRows = (d.progress || []).map(p =>
      `<div class="detail-row"><span>${esc(fmtDate(p.recorded_on))}</span><strong>${p.weight_kg !== null ? `${n(p.weight_kg,1)} kg` : ''}${p.body_fat_percent !== null ? ` · ${n(p.body_fat_percent,1)}% fat` : ''}${p.waist_cm !== null ? ` · waist ${n(p.waist_cm,1)} cm` : ''}</strong></div>`
    ).join('') || '<div class="empty">No progress records yet.</div>';

    const nutritionRows = (d.recentNutrition || []).map(m => {
      const hasNutritionValues = [m.calories,m.protein_g,m.carbohydrates_g,m.fats_g].some(v => v !== null && v !== undefined && v !== '');
      const nutritionLabel = hasNutritionValues
        ? `${m.calories !== null && m.calories !== undefined ? `${n(m.calories)} kcal` : 'Calories not entered'}${m.protein_g !== null && m.protein_g !== undefined ? ` · P ${n(m.protein_g,1)}g` : ''}${m.carbohydrates_g !== null && m.carbohydrates_g !== undefined ? ` · C ${n(m.carbohydrates_g,1)}g` : ''}${m.fats_g !== null && m.fats_g !== undefined ? ` · F ${n(m.fats_g,1)}g` : ''}`
        : 'Nutrition values not entered';
      return `<div class="detail-row nutrition-meal-row"><span>${esc(fmtDate(m.logged_at || m.logged_date))} · ${esc(m.meal_type || 'Meal')} · ${esc(m.food_name)}${m.serving_size ? ` · ${esc(m.serving_size)}` : ''}</span><strong>${nutritionLabel}</strong></div>`;
    }).join('') || '<div class="empty">No meal logs recorded in the last 30 days.</div>';

    const planProgressRows = (d.planProgress || []).map(entry => {
      const reviewed = entry.coach_review_status === 'reviewed';
      const reviewTag = reviewed
        ? '<span class="plan-progress-review reviewed">Reviewed</span>'
        : '<span class="plan-progress-review new">New check-in</span>';
      const duration = entry.duration_minutes ? `${n(entry.duration_minutes)} min` : 'Duration not recorded';
      const effort = entry.difficulty ? String(entry.difficulty) : 'Effort not specified';
      const reviewButton = reviewed
        ? '<span class="coach-review-complete">Review complete</span>'
        : `<button type="button" class="btn btn-primary coach-review-button" data-review-plan-progress="${Number(entry.id)}" data-client-id="${Number(id)}">Mark reviewed</button>`;
      return `<article class="plan-progress-item">
        <div class="plan-progress-item-head">
          <div><strong>${esc(entry.session_title)}</strong><span>${esc(entry.plan_title)} · ${esc(fmtDate(entry.completed_on))}</span></div>
          ${reviewTag}
        </div>
        <div class="plan-progress-item-meta"><span>${esc(duration)}</span><span>${esc(effort)}</span></div>
        ${entry.feedback ? `<p>${esc(entry.feedback)}</p>` : ''}
        <div class="plan-progress-item-actions">${reviewButton}</div>
      </article>`;
    }).join('') || '<div class="empty">No training-plan session check-ins yet.</div>';

    const nutritionDaily = d.nutritionDaily || [];
    const checkins = d.dailyCheckins || [];
    const chart = (rows, key, label, unit, dateKey = 'recorded_on', targetValue = null) => {
      const points = [...rows]
        .filter(row => row[key] !== null && row[key] !== undefined && row[key] !== '' && Number.isFinite(Number(row[key])))
        .sort((a,b) => String(a[dateKey] || '').localeCompare(String(b[dateKey] || '')));
      if (!points.length) return '<div class="empty chart-empty">No recorded data available for this chart yet. Add a progress or activity entry to see the trend.</div>';
      const values = points.map(row => Number(row[key]));
      const target = targetValue !== null && targetValue !== '' && Number.isFinite(Number(targetValue)) && Number(targetValue) > 0 ? Number(targetValue) : null;
      const allValues = target === null ? values : [...values, target];
      let min = Math.min(...allValues), max = Math.max(...allValues);
      const paddingValue = Math.max((max - min) * .18, Math.abs(max || min || 1) * .04, .5);
      min -= paddingValue; max += paddingValue;
      const width = 620, height = 214, left = 48, right = 16, top = 22, bottom = 48;
      const plotWidth = width-left-right, plotHeight = height-top-bottom;
      const xAt = i => left + (points.length === 1 ? plotWidth/2 : i*plotWidth/(points.length-1));
      const yAt = value => top + ((max-value)/(max-min))*plotHeight;
      const coords = points.map((row,i) => ({
        x:xAt(i), y:yAt(Number(row[key])), value:Number(row[key]),
        date:String(row[dateKey] || '').slice(0,10)
      }));
      const path = coords.map((point,i) => `${i?'L':'M'}${point.x.toFixed(1)},${point.y.toFixed(1)}`).join(' ');
      const grid = [0, .5, 1].map(r => {
        const y = top + plotHeight*r, value = max-(max-min)*r;
        return `<line x1="${left}" y1="${y}" x2="${width-right}" y2="${y}" class="coach-chart-gridline"/><text x="${left-8}" y="${y+3}" text-anchor="end" class="coach-chart-axis-label">${n(value,1)}</text>`;
      }).join('');
      const dateLabels = coords.length === 1
        ? `<text x="${coords[0].x}" y="${height-12}" text-anchor="middle" class="coach-chart-date-label">${esc(coords[0].date || 'Recorded')}</text>`
        : coords.filter((_,i)=>i===0||i===coords.length-1||i===Math.floor((coords.length-1)/2)).map(point =>
            `<text x="${point.x}" y="${height-12}" text-anchor="middle" class="coach-chart-date-label">${esc(point.date.slice(5) || point.date)}</text>`
          ).join('');
      const targetMarkup = target === null ? '' : `<line x1="${left}" y1="${yAt(target)}" x2="${width-right}" y2="${yAt(target)}" class="coach-chart-target"/><text x="${width-right}" y="${Math.max(top+10,yAt(target)-6)}" text-anchor="end" class="coach-chart-target-label">Target ${n(target,1)} ${esc(unit)}</text>`;
      return `<div class="coach-chart-wrap"><svg viewBox="0 0 ${width} ${height}" role="img" aria-label="${esc(label)} trend chart" preserveAspectRatio="xMidYMid meet">${grid}${targetMarkup}<path d="${path}" class="coach-chart-line"/>${coords.map(point=>`<circle cx="${point.x}" cy="${point.y}" r="5" class="coach-chart-point"><title>${esc(point.date)}: ${n(point.value,1)} ${esc(unit)}</title></circle>`).join('')}${dateLabels}</svg><div class="coach-chart-caption">${points.length} record(s) · ${points.length===1?'One record only; a trend will appear after more entries.':`${esc(points[0].date)} to ${esc(points[points.length-1].date)}`}</div></div>`;
    };
    const workoutDailyMap = new Map();
    (d.workouts || []).forEach(row => {
      const day = String(row.workout_date || '').slice(0,10);
      if (!day || row.duration_minutes === null || row.duration_minutes === undefined || row.duration_minutes === '') return;
      workoutDailyMap.set(day, (workoutDailyMap.get(day) || 0) + Number(row.duration_minutes));
    });
    const workoutDaily = [...workoutDailyMap.entries()].map(([workout_date, duration_minutes]) => ({workout_date,duration_minutes}));
    const checkinCount = checkins.length;
    const workoutDone = checkins.filter(x => x.workout_status === 'completed').length;
    const nutritionOnTrack = checkins.filter(x => x.nutrition_status === 'on_track').length;
    const hydrationOnTrack = checkins.filter(x => x.hydration_status === 'on_track').length;
    const adherenceRows = checkinCount
      ? `<div class="coach-client-adherence"><div><strong>${workoutDone}/${checkinCount}</strong><span>Workout check-ins completed</span></div><div><strong>${nutritionOnTrack}/${checkinCount}</strong><span>Nutrition check-ins on track</span></div><div><strong>${hydrationOnTrack}/${checkinCount}</strong><span>Hydration check-ins on track</span></div></div>`
      : '<div class="empty">No daily check-ins recorded in the last 30 days. Missing check-ins are unknown, not missed activity.</div>';
    const nutritionTargets = d.nutritionTargets || {};
    const targetCards = nutritionTargets.ready
      ? `<div class="coach-nutrition-targets" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:14px 0">
          <div style="display:flex;flex-direction:column;align-items:flex-start;gap:5px;padding:12px;border:1px solid var(--line,#dce9e2);border-radius:12px;background:var(--surface-soft,#f7fbf8)"><span style="display:block;line-height:1.4;color:var(--muted,#66756d)">Estimated calories</span><strong style="display:block;line-height:1.4">${n(nutritionTargets.calories)} kcal/day</strong></div>
          <div style="display:flex;flex-direction:column;align-items:flex-start;gap:5px;padding:12px;border:1px solid var(--line,#dce9e2);border-radius:12px;background:var(--surface-soft,#f7fbf8)"><span style="display:block;line-height:1.4;color:var(--muted,#66756d)">Protein</span><strong style="display:block;line-height:1.4">${n(nutritionTargets.protein_g)} g/day</strong></div>
          <div style="display:flex;flex-direction:column;align-items:flex-start;gap:5px;padding:12px;border:1px solid var(--line,#dce9e2);border-radius:12px;background:var(--surface-soft,#f7fbf8)"><span style="display:block;line-height:1.4;color:var(--muted,#66756d)">Carbohydrates</span><strong style="display:block;line-height:1.4">${n(nutritionTargets.carbohydrates_g)} g/day</strong></div>
          <div style="display:flex;flex-direction:column;align-items:flex-start;gap:5px;padding:12px;border:1px solid var(--line,#dce9e2);border-radius:12px;background:var(--surface-soft,#f7fbf8)"><span style="display:block;line-height:1.4;color:var(--muted,#66756d)">Fats</span><strong style="display:block;line-height:1.4">${n(nutritionTargets.fats_g)} g/day</strong></div>
        </div><p class="subtle">Targets are estimates from the client's profile and latest recorded weight, not medical prescriptions.</p>`
      : `<div class="empty">${esc(nutritionTargets.reason || 'Estimated daily targets are not available for this client yet.')}</div>`;
    const nutritionSummary = nutritionDaily.length
      ? `<div class="coach-nutrition-summary">${nutritionDaily.slice(-14).reverse().map(day => {
          const comparisons = nutritionTargets.ready ? [
            ['Calories', Number(day.calories), Number(nutritionTargets.calories), 'kcal'],
            ['Protein', Number(day.protein_g), Number(nutritionTargets.protein_g), 'g'],
            ['Carbs', Number(day.carbohydrates_g), Number(nutritionTargets.carbohydrates_g), 'g'],
            ['Fats', Number(day.fats_g), Number(nutritionTargets.fats_g), 'g']
          ].map(([label,value,target,unit]) => {
            const pct = target > 0 ? Math.max(0,Math.min(100,Math.round(value/target*100))) : 0;
            return `<div class="coach-nutrition-metric"><span>${label}: ${n(value,1)} / ${n(target,1)} ${unit}</span><div class="coach-nutrition-track"><i style="width:${pct}%"></i></div></div>`;
          }).join('') : '';
          const hasNutritionValues = Number(day.nutrition_data_count || 0) > 0;
          const intakeMarkup = hasNutritionValues
            ? `<div class="coach-nutrition-intake"><span>${n(day.calories)} kcal</span><span>Protein ${n(day.protein_g,1)} g</span><span>Carbs ${n(day.carbohydrates_g,1)} g</span><span>Fats ${n(day.fats_g,1)} g</span></div>`
            : '<p class="coach-nutrition-missing">Food logged; nutrition values were not entered.</p>';
          return `<article class="coach-nutrition-day"><div class="detail-row"><span><strong>${esc(fmtDate(day.logged_date))}</strong> · ${n(day.meal_count)} meal(s) logged</span><strong>${hasNutritionValues ? `${n(day.calories)} kcal` : 'Values unavailable'}</strong></div>${intakeMarkup}${hasNutritionValues ? comparisons : ''}</article>`;
        }).join('')}</div>`
      : '<div class="empty">No meal logs recorded in the last 30 days. Missing entries do not prove meals were skipped.</div>';

    body.innerHTML = `<div class="modal-body">
      <div class="detail-block"><h3>Fitness profile</h3>${makeRows(profileRows)}</div>
      <div class="detail-columns">
        <div class="detail-block"><h3>Recent workouts</h3>${workoutRows}</div>
        <div class="detail-block"><h3>Progress history</h3>${progressRows}</div>
      </div>
      <div class="detail-block"><h3>Client progress charts</h3><p class="subtle">Charts are based on records saved by the client. Missing entries are not treated as missed activity.</p><div class="coach-progress-chart-grid"><section class="coach-progress-chart"><h4>Body weight</h4>${chart(d.progress || [], 'weight_kg', 'Weight', 'kg', 'recorded_on', c.target_weight_kg)}</section><section class="coach-progress-chart"><h4>Body fat</h4>${chart(d.progress || [], 'body_fat_percent', 'Body fat', '%')}</section><section class="coach-progress-chart"><h4>Waist measurement</h4>${chart(d.progress || [], 'waist_cm', 'Waist', 'cm')}</section><section class="coach-progress-chart"><h4>Hip measurement</h4>${chart(d.progress || [], 'hip_cm', 'Hip', 'cm')}</section><section class="coach-progress-chart"><h4>Workout duration by day · recent 10 logs</h4>${chart(workoutDaily, 'duration_minutes', 'Workout duration', 'min', 'workout_date')}</section><section class="coach-progress-chart"><h4>Daily calorie intake · last 30 days</h4>${chart(nutritionDaily, 'calories', 'Daily calories', 'kcal', 'logged_date')}</section></div></div>
      <div class="detail-block"><h3>Nutrition review · estimated daily targets</h3>${targetCards}<h3>Daily intake review · last 30 days</h3>${nutritionSummary}</div>
      <div class="detail-block"><h3>Meal history · last 30 days</h3>${nutritionRows}</div>
      <div class="detail-block"><h3>Adherence review · last 30 days</h3>${adherenceRows}</div>
      <div class="detail-block plan-progress-detail-block"><h3>Training plan progress</h3>${planProgressRows}</div>
      <p class="subtle">Use client records only for the purpose of the assignment. Check-ins are self-reported and should not be treated as a medical diagnosis.</p>
    </div>`;
  } catch (e) {
    body.innerHTML = `<div class="modal-body"><div class="global-error">${esc(e.message || 'Could not load client details.')}</div></div>`;
  }
}

async function submitForm(formId,endpoint,statusId,successMessage){$(formId).addEventListener('submit',async e=>{e.preventDefault();const form=$(formId),button=form.querySelector('button[type="submit"]'),old=button.textContent;button.disabled=true;button.textContent='Saving…';setStatus(statusId,'');try{const result=await request(`${API}${endpoint}`,{method:'POST',body:new FormData(form),headers:{'X-CSRF-Token':csrf}});setStatus(statusId,result.message||successMessage);showToast(result.message||successMessage);form.reset();if(formId==='planForm')$('planStart').value=new Date().toISOString().slice(0,10);await load();if(formId==='requestForm')section('requests');if(formId==='planForm')section('plans');}catch(err){setStatus(statusId,err.message||'Could not complete this action.',true);}finally{button.disabled=false;button.textContent=old;}});}
submitForm('planForm','training_plans.php','planStatusMessage','Training plan saved.');submitForm('requestForm','request_client.php','requestStatusMessage','Assignment request submitted.');
$('clientSearch').addEventListener('input',renderClients);$('refreshClients').addEventListener('click',load);$('directorySearch')?.addEventListener('input',renderDirectory);$('refreshDirectory')?.addEventListener('click',loadDirectory);$('refreshPlans').addEventListener('click',load);$('refreshRecommendations').addEventListener('click',loadRecommendations);$('closeClientModal').addEventListener('click',()=>$('clientModal').classList.add('hidden'));$('clientModal').addEventListener('click',e=>{if(e.target===$('clientModal'))$('clientModal').classList.add('hidden')});document.addEventListener('keydown',e=>{if(e.key==='Escape')$('clientModal').classList.add('hidden')});
document.addEventListener('click', async e => {
  const directoryRequest=e.target.closest('[data-directory-request]');
  if(directoryRequest){$('clientEmail').value=directoryRequest.dataset.directoryRequest;section('requests');$('clientEmail').focus();return;}
  const exportPeriodic = e.target.closest('[data-export-periodic-report]');
  if (exportPeriodic) {
    printPeriodicReport();
    return;
  }
  const periodicView = e.target.closest('[data-periodic-report-index]');
  if (periodicView) {
    const report = periodicReportHistoryData[Number(periodicView.dataset.periodicReportIndex)];
    if (report) {
      renderPeriodicReport(report);
      $('periodicReportResult')?.scrollIntoView({behavior:'smooth', block:'start'});
    } else {
      showToast('This saved report could not be opened. Refresh the report list and try again.');
    }
    return;
  }

  const detail = e.target.closest('[data-client-detail]');
  if (detail) {
    showClient(detail.dataset.clientDetail);
    return;
  }

  const makePlan = e.target.closest('[data-plan-for]');
  if (makePlan) {
    section('plans');
    $('planClient').value = makePlan.dataset.planFor;
    return;
  }

  const save = e.target.closest('[data-save-plan-status]');
  if (save) {
    const id = save.dataset.savePlanStatus;
    const status = $(`planStatus-${id}`).value;
    save.disabled = true;
    try {
      const result = await request(`${API}training_plans.php`, {
        method: 'POST',
        body: new URLSearchParams({ action: 'status', plan_id: id, status }),
        headers: { 'X-CSRF-Token': csrf }
      });
      showToast(result.message || 'Plan status updated.');
      await load();
      section('plans');
    } catch (err) {
      showToast(err.message || 'Could not update status.');
    } finally {
      save.disabled = false;
    }
    return;
  }

  const editRecommendation = e.target.closest('[data-rec-edit]');
  if (editRecommendation) {
    editingPublishedRecommendations.add(Number(editRecommendation.dataset.recEdit));
    renderRecommendations();
    return;
  }

  const cancelRecommendationEdit = e.target.closest('[data-rec-cancel]');
  if (cancelRecommendationEdit) {
    editingPublishedRecommendations.delete(Number(cancelRecommendationEdit.dataset.recCancel));
    renderRecommendations();
    return;
  }

  const recommendationAction = e.target.closest('[data-rec-action], [data-rec-approve], [data-rec-reject]');
  if (recommendationAction) {
    submitRecommendationAction(recommendationAction);
    return;
  }

  const review = e.target.closest('[data-review-plan-progress]');
  if (review) {
    const progressId = review.dataset.reviewPlanProgress;
    const clientId = review.dataset.clientId;
    review.disabled = true;
    const oldText = review.textContent;
    review.textContent = 'Saving…';
    try {
      const result = await request(`${API}plan_progress.php`, {
        method: 'POST',
        body: new URLSearchParams({ progress_id: progressId, client_id: clientId }),
        headers: { 'X-CSRF-Token': csrf }
      });
      showToast(result.message || 'Session progress marked as reviewed.');
      await showClient(clientId);
    } catch (err) {
      showToast(err.message || 'Could not update session review.');
      review.disabled = false;
      review.textContent = oldText;
    }
  }
});


async function fillAssignedClientSelects(){try{if(!data)await load();const clients=data?.clients||[];['noteClient','scheduleClient'].forEach(id=>{const el=$(id);if(!el)return;const keep=el.value;const first=id==='scheduleClient'?'<option value="">General / unavailable</option>':'<option value="">Choose a client</option>';el.innerHTML=first+clients.map(c=>`<option value="${Number(c.client_id)}">${esc(c.full_name)} — ${esc(c.email)}</option>`).join('');if(keep)el.value=keep;});}catch(e){showToast(e.message||'Could not load assigned clients.');}}
async function loadCoachNotes(){const el=$('coachNotesList');if(!el)return;el.innerHTML='<div class="empty">Loading notes…</div>';try{const d=await request(`${API}notes.php`);el.innerHTML=(d.notes||[]).length?(d.notes||[]).map(x=>`<article class="request-card"><div class="request-head"><strong>${esc(x.title)}</strong><span class="tag">${esc(fmtDate(x.note_date))}</span></div><p><strong>${esc(x.client_name)}</strong> · <span class="tag">${x.visibility==='shared'?'Shared with client':'Private'}</span></p><p>${esc(x.body).replace(/\n/g,'<br>')}</p><div class="card-actions"><button class="btn btn-danger" data-delete-note="${Number(x.id)}">Delete note</button></div></article>`).join(''):'<div class="empty">No notes saved yet.</div>';}catch(e){el.innerHTML=`<div class="empty">${esc(e.message)}</div>`;}}
let editingScheduleEventId=null;
function resetScheduleForm(){
  editingScheduleEventId=null;
  $('scheduleEventId').value='';
  $('coachScheduleForm').reset();
  $('scheduleDate').value=new Date().toISOString().slice(0,10);
  $('saveCoachSchedule').textContent='Save schedule';
  $('cancelScheduleEdit').classList.add('hidden');
  setStatus('coachScheduleStatus','');
}
function beginScheduleEdit(event){
  if(!event||event.status!=='scheduled')return;
  editingScheduleEventId=Number(event.id);
  $('scheduleEventId').value=String(event.id);
  $('scheduleClient').value=event.client_id?String(event.client_id):'';
  $('scheduleTitle').value=event.title||'';
  $('scheduleDate').value=String(event.session_date||'').slice(0,10);
  $('scheduleStart').value=String(event.start_time||'').slice(0,5);
  $('scheduleEnd').value=String(event.end_time||'').slice(0,5);
  $('scheduleLocation').value=event.location||'';
  $('scheduleDetails').value=event.details||'';
  $('saveCoachSchedule').textContent='Save changes';
  $('cancelScheduleEdit').classList.remove('hidden');
  setStatus('coachScheduleStatus','Editing scheduled session. Saving will update the existing appointment.');
  $('coachScheduleForm').scrollIntoView({behavior:'smooth',block:'start'});
}
async function loadCoachSchedule(){
 const el=$('coachScheduleList');if(!el)return;
 el.innerHTML='<div class="empty">Loading schedule…</div>';
 try{
  const d=await request(`${API}schedule.php`);
  scheduleEvents=Array.isArray(d.events)?d.events:[];
  el.innerHTML=scheduleEvents.length?scheduleEvents.map(x=>`<article class="request-card schedule-event-card">
   <div class="request-head"><strong>${esc(x.title)}</strong><span class="tag schedule-status-${esc(x.status)}">${esc(x.status)}</span></div>
   <p><strong>${esc(fmtDate(x.session_date))}</strong> · ${esc(String(x.start_time||'').slice(0,5))}–${esc(String(x.end_time||'').slice(0,5))} ${x.client_name?`· ${esc(x.client_name)}`:'· General session'}</p>
   ${x.location?`<p>${esc(x.location)}</p>`:''}${x.details?`<p>${esc(x.details).replace(/\n/g,'<br>')}</p>`:''}
   ${x.status==='scheduled'?`<div class="card-actions"><button type="button" class="btn" data-edit-event="${Number(x.id)}">Edit / reschedule</button><button type="button" class="btn btn-primary" data-complete-event="${Number(x.id)}">Mark completed</button><button type="button" class="btn btn-danger" data-cancel-event="${Number(x.id)}">Cancel session</button></div>`:''}
  </article>`).join(''):'<div class="empty">No scheduled sessions yet.</div>';
 }catch(e){el.innerHTML=`<div class="empty">${esc(e.message)}</div>`;}
}
$('noteDate').value=new Date().toISOString().slice(0,10);$('scheduleDate').value=new Date().toISOString().slice(0,10);
$('coachNoteForm')?.addEventListener('submit',async e=>{e.preventDefault();const b=e.currentTarget.querySelector('button[type="submit"]');b.disabled=true;try{const d=await request(`${API}notes.php`,{method:'POST',body:new URLSearchParams({client_id:$('noteClient').value,note_date:$('noteDate').value,title:$('noteTitle').value,body:$('noteBody').value,visibility:$('noteShareWithClient')?.checked?'shared':'private'}),headers:{'X-CSRF-Token':csrf}});showToast(d.message||'Note saved.');$('noteTitle').value='';$('noteBody').value='';if($('noteShareWithClient'))$('noteShareWithClient').checked=false;loadCoachNotes();}catch(err){setStatus('coachNoteStatus',err.message,true);}finally{b.disabled=false;}});
$('coachScheduleForm')?.addEventListener('submit',async e=>{
 e.preventDefault();const b=$('saveCoachSchedule');b.disabled=true;
 try{
  const payload={id:editingScheduleEventId?String(editingScheduleEventId):'',client_id:$('scheduleClient').value,title:$('scheduleTitle').value,session_date:$('scheduleDate').value,start_time:$('scheduleStart').value,end_time:$('scheduleEnd').value,location:$('scheduleLocation').value,details:$('scheduleDetails').value};
  const d=await request(`${API}schedule.php`,{method:'POST',body:new URLSearchParams(payload),headers:{'X-CSRF-Token':csrf}});
  showToast(d.message||'Schedule saved.');resetScheduleForm();await loadCoachSchedule();
 }catch(err){setStatus('coachScheduleStatus',err.message,true);}finally{b.disabled=false;}
});
$('cancelScheduleEdit')?.addEventListener('click',resetScheduleForm);
$('refreshCoachNotes')?.addEventListener('click',loadCoachNotes);$('refreshCoachSchedule')?.addEventListener('click',loadCoachSchedule);
document.addEventListener('click',async e=>{
 const note=e.target.closest('[data-delete-note]');
 if(note){if(!confirm('Delete this coaching note?'))return;try{await request(`${API}notes.php`,{method:'DELETE',body:new URLSearchParams({id:note.dataset.deleteNote}),headers:{'X-CSRF-Token':csrf}});showToast('Note deleted.');loadCoachNotes();}catch(err){showToast(err.message);}}
 const edit=e.target.closest('[data-edit-event]');
 if(edit){const event=scheduleEvents.find(x=>Number(x.id)===Number(edit.dataset.editEvent));beginScheduleEdit(event);}
 const complete=e.target.closest('[data-complete-event]');
 if(complete){if(!confirm('Mark this coaching session as completed?'))return;try{const d=await request(`${API}schedule.php`,{method:'POST',body:new URLSearchParams({action:'complete',id:complete.dataset.completeEvent}),headers:{'X-CSRF-Token':csrf}});showToast(d.message||'Session completed.');await loadCoachSchedule();}catch(err){showToast(err.message);}}
 const ev=e.target.closest('[data-cancel-event]');
 if(ev){if(!confirm('Cancel this scheduled session?'))return;try{await request(`${API}schedule.php`,{method:'DELETE',body:new URLSearchParams({id:ev.dataset.cancelEvent}),headers:{'X-CSRF-Token':csrf}});showToast('Session cancelled.');loadCoachSchedule();}catch(err){showToast(err.message);}}
});
$('signOutBtn').addEventListener('click',async()=>{if(!confirm('Sign out of FitWell Coach?'))return;try{await fetch('../api/auth/logout.php',{method:'POST',credentials:'same-origin',headers:{Accept:'application/json'}})}finally{window.location.href='../index.html'}});
$('refreshCoachAiHistory')?.addEventListener('click',loadCoachAiSummaryHistory);$('coachAiSummaryClient')?.addEventListener('change',loadCoachAiSummaryHistory);$('generateCoachAiSummary')?.addEventListener('click',generateCoachAiClientSummary);
$('refreshPeriodicReportHistory')?.addEventListener('click',loadPeriodicReportHistory);$('periodicReportClient')?.addEventListener('change',loadPeriodicReportHistory);$('generatePeriodicReport')?.addEventListener('click',generatePeriodicReport);
$('planStart').value=new Date().toISOString().slice(0,10);load();
})();
