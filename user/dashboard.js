(() => {
  'use strict';
  const API = '../api/user/';
  const state = { csrf: '', data: null, trainingPlans: [], activeProgressPlans: [], planProgressHistory: [], performanceTracker: null, dailyCheckin: null };
  const titles = { overview: 'Overview', plans: 'My training plan', planprogress: 'Plan progress', profile: 'Fitness profile', workouts: 'Workouts', nutrition: 'Nutrition & water', progress: 'Progress tracking', insights: 'AI insights', coachfeedback: 'Coach feedback' };
  const $ = (id) => document.getElementById(id);
  let toastTimer;
  function esc(value) { return String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
  function number(value, decimals = 0) { if (value === null || value === undefined || value === '') return '—'; return Number(value).toLocaleString(undefined, { maximumFractionDigits: decimals }); }
  function dateLabel(value) { if (!value) return '—'; const d = new Date(`${String(value).slice(0,10)}T12:00:00`); return Number.isNaN(d.getTime()) ? esc(value) : d.toLocaleDateString(undefined,{month:'short',day:'numeric',year:'numeric'}); }
  function localDateInputValue(){const d=new Date();d.setMinutes(d.getMinutes()-d.getTimezoneOffset());return d.toISOString().slice(0,10);}
  function dateTimeLabel(value) { if (!value) return '—'; const d = new Date(String(value).replace(' ','T')); return Number.isNaN(d.getTime()) ? esc(value) : d.toLocaleDateString(undefined,{month:'short',day:'numeric'}); }
  function toast(message) { const node=$('toast'); node.textContent=message; node.classList.add('show'); clearTimeout(toastTimer); toastTimer=setTimeout(()=>node.classList.remove('show'),3000); }
  function setStatus(id, message, isError = false) { const el=$(id); if(!el)return; el.textContent=message; el.classList.toggle('error',isError); }
  function showGlobalError(message) { const el=$('globalError'); el.textContent=message; el.classList.remove('hidden'); }
  function clearGlobalError() { $('globalError').classList.add('hidden'); $('globalError').textContent=''; }
  function selectSection(name) {
    document.querySelectorAll('.page-section').forEach(s=>s.classList.toggle('active',s.id===`section-${name}`));
    document.querySelectorAll('.nav-link').forEach(b=>b.classList.toggle('active',b.dataset.section===name));
    $('pageTitle').textContent=titles[name]||'Overview';
    document.getElementById('sidebar').classList.remove('open');
    window.scrollTo({top:0,behavior:'smooth'});
    if (name === 'plans') loadTrainingPlans();
    if (name === 'planprogress') loadPlanProgress();
    if (name === 'progress') { loadProgressReport(); loadProgressPhotos(); loadProgressAnalysis(); loadPlateauDetection(); loadPredictiveAnalytics(); }
    if (name === 'insights') loadAdaptationHistory();
    if (name === 'coachfeedback') loadCoachFeedback();
    if (name === 'workouts') { loadPerformanceTracker(); loadDailyCheckin(); }
    if (name === 'overview') loadDailyCheckin();
  }
  document.querySelectorAll('.nav-link').forEach(b=>b.addEventListener('click',()=>selectSection(b.dataset.section)));
  document.querySelectorAll('[data-goto]').forEach(b=>b.addEventListener('click',()=>selectSection(b.dataset.goto)));
  $('mobileNav').addEventListener('click',()=>document.getElementById('sidebar').classList.toggle('open'));
  const restTimerIntervals = new Map();
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-rest-timer]');
    if (!button) return;
    const card = button.closest('.training-exercise-item, .v4-performance-exercise, .fw-rest-period-item');
    const display = card?.querySelector('[data-rest-display]');
    if (!display) return;
    const key = button.dataset.timerKey || (button.dataset.timerKey = `rest-${Math.random().toString(36).slice(2)}`);
    if (restTimerIntervals.has(key)) {
      clearInterval(restTimerIntervals.get(key)); restTimerIntervals.delete(key);
      button.textContent = 'Start rest'; display.textContent = 'Timer paused'; return;
    }
    let remaining = Math.max(1, Math.min(3600, Number(button.dataset.restTimer) || 0));
    if (!remaining) { display.textContent = 'No rest period set'; return; }
    button.textContent = 'Pause timer';
    const render = () => { display.textContent = `Rest remaining: ${Math.floor(remaining/60)}:${String(remaining%60).padStart(2,'0')}`; };
    render();
    const interval = window.setInterval(() => {
      remaining -= 1;
      if (remaining <= 0) {
        clearInterval(interval); restTimerIntervals.delete(key);
        display.textContent = 'Rest complete — continue when ready'; button.textContent = 'Start again';
        toast('Rest period complete. Continue when you feel ready.');
      } else render();
    }, 1000);
    restTimerIntervals.set(key, interval);
  });

  async function request(url, options={}) {
    const response=await fetch(url,{credentials:'same-origin',headers:{'Accept':'application/json',...(options.headers||{})},...options});
    const result=await response.json().catch(()=>null);
    if(response.status===401){window.location.href='../?login=1';throw new Error('Please sign in again.');}
    if(response.status===403){throw new Error((result&&result.message)||'This action is not allowed for your account.');}
    if(!result||typeof result.ok!=='boolean')throw new Error('The server returned an unexpected response. Check Apache and PHP logs.');
    if(!response.ok||!result.ok)throw new Error(result.message||'The request could not be completed.');
    return result;
  }
  async function loadCoachFeedback() {
    const root = $('coachFeedbackList');
    if (!root) return;
    root.innerHTML = '<div class="empty-state panel">Loading shared feedback…</div>';
    try {
      const result = await request(`${API}coach_feedback.php`);
      const notes = Array.isArray(result.notes) ? result.notes : [];
      root.innerHTML = notes.length ? notes.map(note => `<article class="panel">
        <div class="panel-head"><div><h2>${esc(note.title || 'Coach feedback')}</h2><p>${esc(note.coach_name || 'Your coach')} · ${dateLabel(note.note_date)}</p></div><span class="tag">Shared with you</span></div>
        <p>${esc(note.body || '').replace(/\n/g, '<br>')}</p>
      </article>`).join('') : '<div class="empty-state panel">Your coach has not shared any feedback yet. Shared coaching notes will appear here.</div>';
    } catch (error) {
      root.innerHTML = `<div class="empty-state panel">${esc(error.message || 'Could not load coach feedback.')}</div>`;
    }
  }

  async function loadData() {
    clearGlobalError();
    try { state.data=await request(`${API}dashboard.php`); state.csrf=state.data.csrfToken||''; renderAll(); }
    catch(e){showGlobalError(e.message||'Could not load dashboard. Make sure Apache and MySQL are running.');}
  }
  function renderNutritionTargets(targets, stats) {
    const setup = $('nutritionTargetsSetup');
    const grid = $('nutritionTargetsGrid');
    if (!setup || !grid) return;
    const t = targets || {};
    const st = stats || {};
    if (!t.ready) {
      setup.textContent = t.reason || 'Complete your fitness profile and record your current weight to calculate estimated nutrition targets.';
      setup.classList.remove('hidden');
      if (!t.water_ready) { grid.classList.add('hidden'); return; }
      grid.classList.remove('hidden');
      grid.querySelectorAll('.nutrition-target-card:not(.nutrition-target-water)').forEach(card => card.classList.add('hidden'));
    } else {
      setup.classList.add('hidden'); grid.classList.remove('hidden');
      grid.querySelectorAll('.nutrition-target-card').forEach(card => card.classList.remove('hidden'));
      $('nutritionTargetsBasis').textContent = t.basis || 'Personalized estimates based on your saved fitness profile.';
    }
    const waterBasis = $('waterTargetBasis');
    if (waterBasis) waterBasis.textContent = t.water_basis || 'General hydration estimate; individual needs vary.';
    const values = [
      ['targetCalories', t.calories], ['targetProtein', t.protein_g],
      ['targetCarbs', t.carbohydrates_g], ['targetFats', t.fats_g], ['targetWater', t.water_ml]
    ];
    values.forEach(([id, value]) => { const node = $(id); if (node) node.textContent = number(value); });
    $('consumedCalories').textContent = number(st.caloriesToday || 0);
    $('consumedProtein').textContent = number(st.proteinToday || 0, 1);
    $('consumedCarbs').textContent = number(st.carbohydratesToday || 0, 1);
    $('consumedFats').textContent = number(st.fatsToday || 0, 1);
    $('consumedWater').textContent = number(st.waterMlToday || 0);
    const setProgress = (id, current, target) => {
      const node = $(id); if (!node) return;
      const pct = Number(target) > 0 ? Math.max(0, Math.min(100, (Number(current || 0) / Number(target)) * 100)) : 0;
      node.style.width = `${pct.toFixed(1)}%`;
    };
    setProgress('caloriesProgress', st.caloriesToday, t.calories);
    setProgress('waterProgress', st.waterMlToday, t.water_ml);
  }

  function renderAll(){ const d=state.data; if(!d)return;
    const name=d.user.fullName||'there'; $('welcomeName').textContent=name.split(/\s+/)[0]; $('userNameTop').textContent=name; $('avatar').textContent=name.trim().charAt(0).toUpperCase()||'U';
    $('todayLabel').textContent=new Date().toLocaleDateString(undefined,{weekday:'short',month:'short',day:'numeric'});
    $('statWorkoutsWeek').textContent=number(d.stats.workoutsThisWeek); $('statMinutesWeek').textContent=number(d.stats.minutesThisWeek); $('statCalories').textContent=number(d.stats.caloriesToday); $('statWater').textContent=number(d.stats.waterMlToday);
    if($('nutritionCaloriesToday'))$('nutritionCaloriesToday').textContent=number(d.stats.caloriesToday);
    if($('nutritionWaterToday'))$('nutritionWaterToday').textContent=number(d.stats.waterMlToday);
    renderNutritionTargets(d.nutritionTargets || {}, d.stats || {});
    $('focusGoal').textContent=d.profile.fitness_goal||'Complete your profile'; $('focusDescription').textContent=d.profile.fitness_goal?'Your saved goal is shown here. Recommendations will depend on your recorded information and validated AI functions.':'Set your fitness goal and activity level to personalize your workspace.';
    $('focusActivity').textContent=activityName(d.profile.activity_level); $('focusWeight').textContent=d.stats.latestWeightKg===null?'No record yet':`${number(d.stats.latestWeightKg,1)} kg${d.stats.weightChangeKg===null?'':` (${d.stats.weightChangeKg>0?'+':''}${number(d.stats.weightChangeKg,1)} kg vs previous record)`}`;
    renderChart(d.weeklyActivity||[]); renderWorkoutTable($('overviewWorkouts'),(d.workouts||[]).slice(0,5),true); renderWorkoutList(); renderMeals(); renderProgress(); renderInsights(); fillProfile(d.profile||{}, d.user||{});
  }
  async function loadTrainingPlans() {
    const root = $('trainingPlansList');
    if (!root) return;
    root.innerHTML = '<div class="empty-state panel">Loading your training plans…</div>';
    const refreshButton = $('refreshTrainingPlans');
    if (refreshButton) refreshButton.disabled = true;
    try {
      const result = await request(`${API}training_plans.php`);
      state.trainingPlans = Array.isArray(result.plans) ? result.plans : [];
      renderTrainingPlans();
    } catch (error) {
      root.innerHTML = `<div class="empty-state panel">${esc(error.message || 'Could not load training plans. Please try again.')}</div>`;
    } finally {
      if (refreshButton) refreshButton.disabled = false;
    }
  }



function renderTrainingPlans() {
  const root = $('trainingPlansList');
  if (!root) return;

  const items = state.trainingPlans || [];

  if (!items.length) {
    root.innerHTML = `
      <article class="panel empty-state">
        No active or completed training plans have been shared with you yet.
        Your coach's plan will appear here after it is set to Active.
      </article>`;
    return;
  }

  root.innerHTML = items.map(plan => {
    const status = String(plan.status || '').toLowerCase();
    const statusLabel = status === 'completed' ? 'Completed' : 'Active';

    const exercises = Array.isArray(plan.exercises)
      ? plan.exercises
      : [];

    const exerciseHtml = exercises.length
      ? exercises.map((exercise, index) => {
          const name = String(exercise.name || 'Exercise');
          const sets = exercise.sets ?? '—';
          const reps = exercise.reps ?? '—';
          const rest = exercise.rest_seconds ?? '—';

          return `
            <article class="list-item training-exercise-item">

              <div class="list-item-head">
                <div>
                  <h3>${index + 1}. ${esc(name)}</h3>
                  <p>Coach-prescribed exercise</p>
                </div>
              </div>

              <div class="item-metrics">
                <span>${esc(sets)} sets</span>
                <span>${esc(reps)}</span>
                <span>${esc(rest)} sec rest</span>
              </div>
              ${Number(rest) > 0 ? `<div class="training-rest-timer"><button class="btn btn-secondary" type="button" data-rest-timer="${Math.min(300, Math.max(1, Number(rest)||0))}">Start rest</button><span data-rest-display role="status" aria-live="polite">Rest timer ready</span></div>` : '<p class="form-help">No rest period was prescribed for this exercise.</p>'}
              ${window.FitWellExerciseDemo ? `<details class="fw-plan-demo-details"><summary>Watch demonstration and view form guide</summary>${window.FitWellExerciseDemo.renderSingleExercise(name, {}, `plan-${plan.id || 'item'}-${index}`)}</details>` : ''}
            </article>
          `;
        }).join('')
      : `
        <div class="empty-state">
          Your coach has not added exercises to this plan yet.
        </div>
      `;

    return `
      <article class="panel training-plan-card">

        <div class="training-plan-head">
          <div>
            <div class="eyebrow green">
              COACH-SHARED TRAINING PLAN
            </div>

            <h2>${esc(plan.title)}</h2>

            <p>
              Prepared by ${esc(plan.coach_name || 'your coach')}
            </p>
          </div>

          <span class="training-plan-status ${
            status === 'completed' ? 'completed' : 'active'
          }">
            ${statusLabel}
          </span>
        </div>

        <div class="training-plan-meta">
          <div>
            <span>Main goal</span>
            <strong>${esc(plan.goal || 'Not specified')}</strong>
          </div>

          <div>
            <span>Start date</span>
            <strong>${dateLabel(plan.start_date)}</strong>
          </div>

          <div>
            <span>End date</span>
            <strong>${plan.end_date
              ? dateLabel(plan.end_date)
              : 'Not specified'}</strong>
          </div>
        </div>

        <div class="training-plan-details">
          <h3>Plan details</h3>
          <p>${esc(plan.plan_details || '')}</p>
        </div>

        <section class="training-plan-exercises">
          <div class="eyebrow green">
            COACH'S EXERCISE GUIDE
          </div>

          <h3>Assigned exercises</h3>

          ${exerciseHtml}
        </section>

        <div class="training-plan-footer">
          <span>Last updated ${dateLabel(plan.updated_at)}</span>
          <span>This plan is provided by your verified coach.</span>
        </div>

      </article>
    `;
  }).join('');
  if (window.FitWellExerciseDemo) window.FitWellExerciseDemo.hydrate(root);
}

  async function loadPlanProgress() {
    const historyRoot = $('planProgressHistory');
    if (!historyRoot) return;
    historyRoot.innerHTML = '<div class="empty-state">Loading session history…</div>';
    const refreshButton = $('refreshPlanProgress');
    if (refreshButton) refreshButton.disabled = true;
    try {
      const result = await request(`${API}training_plan_progress.php`);
      state.activeProgressPlans = Array.isArray(result.activePlans) ? result.activePlans : [];
      state.planProgressHistory = Array.isArray(result.history) ? result.history : [];
      if (result.csrfToken) state.csrf = result.csrfToken;
      renderPlanProgressPlans();
      renderPlanProgressHistory();
    } catch (error) {
      historyRoot.innerHTML = `<div class="empty-state">${esc(error.message || 'Could not load session history.')}</div>`;
      const select = $('planProgressPlanId');
      if (select) select.innerHTML = '<option value="">Could not load active plans</option>';
    } finally {
      if (refreshButton) refreshButton.disabled = false;
    }
  }
  function renderPlanProgressPlans() {
    const select = $('planProgressPlanId');
    const submitButton = $('savePlanProgressBtn');
    if (!select) return;
    const items = state.activeProgressPlans || [];
    if (!items.length) {
      select.innerHTML = '<option value="">No active coach-shared plan available</option>';
      select.disabled = true;
      if (submitButton) submitButton.disabled = true;
      setStatus('planProgressStatus', 'Your coach must assign an active training plan before you can log plan progress.');
      return;
    }
    const prior = select.value;
    select.disabled = false;
    select.innerHTML = '<option value="">Choose an active plan</option>' + items.map(p =>
      `<option value="${Number(p.id)}">${esc(p.title)} · ${esc(p.coach_name || 'Coach')}</option>`
    ).join('');
    if (items.some(p => String(p.id) === prior)) select.value = prior;
    if (submitButton) submitButton.disabled = false;
    setStatus('planProgressStatus', '');
  }
  function renderPlanProgressHistory() {
    const root = $('planProgressHistory');
    if (!root) return;
    const items = state.planProgressHistory || [];
    if (!items.length) {
      root.innerHTML = '<div class="empty-state">No plan sessions recorded yet. After you complete a session, save a check-in here.</div>';
      return;
    }
    root.innerHTML = items.map(item => {
      const reviewed = item.coach_review_status === 'reviewed';
      const duration = item.duration_minutes ? `${number(item.duration_minutes)} min` : 'Duration not recorded';
      const effort = item.difficulty ? String(item.difficulty).replaceAll('_', ' ') : 'Effort not specified';
      return `<article class="plan-progress-entry">
        <div class="list-item-head">
          <div><h3>${esc(item.session_title)}</h3><p>${esc(item.plan_title)} · ${dateLabel(item.completed_on)}</p></div>
          <span class="plan-progress-review ${reviewed ? 'reviewed' : 'new'}">${reviewed ? 'Reviewed by coach' : 'Awaiting coach review'}</span>
        </div>
        <div class="item-metrics"><span>${esc(duration)}</span><span>${esc(effort)}</span></div>
        ${item.feedback ? `<p class="plan-progress-feedback">${esc(item.feedback)}</p>` : ''}
      </article>`;
    }).join('');
  }
  async function submitPlanProgressForm() {
    const form = $('planProgressForm');
    if (!form) return;
    form.addEventListener('submit', async event => {
      event.preventDefault();
      const button = $('savePlanProgressBtn');
      const oldLabel = button.textContent;
      button.disabled = true;
      button.textContent = 'Saving…';
      setStatus('planProgressStatus', '');
      try {
        const result = await request(`${API}training_plan_progress.php`, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-CSRF-Token': state.csrf }
        });
        setStatus('planProgressStatus', result.message || 'Session check-in saved.');
        toast(result.message || 'Session check-in saved.');
        form.reset();
        $('planProgressCompletedOn').value = new Date().toISOString().slice(0, 10);
        await loadPlanProgress();
      } catch (error) {
        setStatus('planProgressStatus', error.message || 'Could not save this session check-in.', true);
      } finally {
        button.textContent = oldLabel;
        button.disabled = (state.activeProgressPlans || []).length === 0;
      }
    });
  }

    function activityName(value){return ({sedentary:'Sedentary',lightly_active:'Lightly active',moderately_active:'Moderately active',very_active:'Very active',extremely_active:'Extremely active'})[value]||'Not set';}
  function renderChart(items){const root=$('weeklyChart'); if(!items.length){root.innerHTML='<div class="empty-state">No activity data yet.</div>';return;} const max=Math.max(1,...items.map(i=>Number(i.count||0))); root.innerHTML=items.map(i=>{const count=Number(i.count||0);const h=count?Math.max(8,(count/max)*120):4;return `<div class="bar-day" title="${esc(i.date)}: ${count} workout entries"><div class="bar-track"><div class="bar-fill ${count?'has-data':''}" style="height:${h}px"></div></div><strong>${count||''}</strong><span>${esc(i.label)}</span></div>`;}).join('');const total=items.reduce((sum,i)=>sum+Number(i.count||0),0);$('weeklyActivityTotal').textContent=`${total} entr${total===1?'y':'ies'} in 7 days`;}
  function renderWorkoutTable(target,items,compact=false){if(!items.length){target.innerHTML='<div class="empty-state">No workouts logged yet. Add your first entry from Workouts.</div>';return;}target.innerHTML=`<table class="data-table"><thead><tr><th>Date</th><th>Exercise</th><th>Duration</th><th>Difficulty</th></tr></thead><tbody>${items.map(i=>`<tr><td>${dateLabel(i.workout_date)}</td><td><strong>${esc(i.exercise_name)}</strong>${i.sets_count?`<br><small>${esc(i.sets_count)} sets${i.reps_per_set?` · ${esc(i.reps_per_set)} reps`:''}</small>`:''}</td><td>${i.duration_minutes?`${number(i.duration_minutes)} min`:'—'}</td><td>${i.difficulty?`<span class="tag">${esc(i.difficulty)}</span>`:'—'}</td></tr>`).join('')}</tbody></table>`;}
  function renderWorkoutList(){const items=state.data.workouts||[];const el=$('workoutHistory');if(!items.length){el.innerHTML='<div class="empty-state">No workout history yet. Your saved workouts will appear here.</div>';return;}el.innerHTML=items.map(i=>`<div class="list-item"><div class="list-item-head"><div><h3>${esc(i.exercise_name)}</h3><p>${dateLabel(i.workout_date)}${i.difficulty?` · ${esc(i.difficulty)}`:''}</p></div><span class="tag">${i.duration_minutes?`${number(i.duration_minutes)} min`:'Logged'}</span></div><div class="item-metrics">${i.sets_count?`<span>${number(i.sets_count)} sets</span>`:''}${i.reps_per_set?`<span>${esc(i.reps_per_set)} reps</span>`:''}${i.weight_kg!==null?`<span>${number(i.weight_kg,1)} kg</span>`:''}</div>${i.notes?`<p style="margin-top:8px">${esc(i.notes)}</p>`:''}</div>`).join('');}
  function renderDailyAiWorkout(){
    const root=$('dailyAiWorkout');
    if(!root)return;
    const program=state.performanceTracker?.program;
    if(!program||!Array.isArray(program.sessions)||!program.sessions.length){
      root.innerHTML='<div class="empty-state">No published AI-generated workout is available yet. Generate your personalized program in AI Insights, then return here to view it.</div>';
      return;
    }
    const sessions=program.sessions.map((session,index)=>{
      const exercises=Array.isArray(session.exercises)?session.exercises:[];
      const exerciseHtml=exercises.map((exercise,exerciseIndex)=>{
        const rest=Math.max(0,Number(exercise.rest_seconds)||0);
        return `<article class="v4-performance-exercise"><div class="v4-performance-exercise-head"><div><span class="v4-performance-kicker">EXERCISE ${exerciseIndex+1}</span><h3>${esc(exercise.name||`Exercise ${exerciseIndex+1}`)}</h3><p>${esc(exercise.planned_sets??'—')} sets · ${esc(exercise.planned_reps??'—')} reps · ${rest>0?`${number(rest)} sec rest`:'No prescribed rest'}</p></div></div>${rest>0?`<div class="training-rest-timer"><button class="btn btn-secondary" type="button" data-rest-timer="${Math.min(3600,rest)}">Start rest</button><span data-rest-display role="status" aria-live="polite">Timer ready · ${Math.floor(rest/60)}:${String(rest%60).padStart(2,'0')}</span></div>`:''}</article>`;
      }).join('');
      return `<section class="v4-performance-session"><div class="v4-performance-session-head"><div><span class="v4-performance-kicker">WORKOUT SESSION ${index+1}</span><h3>${esc(session.label||`Session ${index+1}`)}</h3></div><span class="v4-performance-session-count">${exercises.length} exercises</span></div><div class="v4-performance-exercise-list">${exerciseHtml}</div></section>`;
    }).join('');
    root.innerHTML=`<div class="v4-performance-summary"><div><strong>${esc(program.title||'Your personalized AI workout')}</strong><p>Generated from your fitness profile and current program. Follow the prescribed exercises and record only what you actually complete.</p></div></div>${sessions}`;
  }

  function renderRestPeriods(){
    const root=$('workoutRestPeriods');
    if(!root)return;
    const program=state.performanceTracker?.program;
    if(!program||!Array.isArray(program.sessions)||!program.sessions.length){
      root.innerHTML=`<div class="empty-state">No active AI workout with prescribed rest periods is available yet. Once a personalized workout is published, each exercise's recovery time will appear here.</div>`;
      return;
    }
    const rows=[];
    program.sessions.forEach((session,sessionIndex)=>{
      (Array.isArray(session.exercises)?session.exercises:[]).forEach((exercise,exerciseIndex)=>{
        const seconds=Math.max(0,Number(exercise.rest_seconds)||0);
        rows.push({session:session.label||`Session ${sessionIndex+1}`,name:exercise.name||`Exercise ${exerciseIndex+1}`,seconds,sessionIndex,exerciseIndex});
      });
    });
    const prescribed=rows.filter(row=>row.seconds>0);
    if(!prescribed.length){root.innerHTML='<div class="empty-state">Your current workout does not include prescribed rest durations.</div>';return;}
    root.innerHTML=`<div class="fw-rest-periods-intro">Rest durations below come from your current AI workout plan. Use the timer during recovery between sets.</div><div class="fw-rest-periods-grid">${prescribed.map(row=>`<article class="fw-rest-period-item"><div class="fw-rest-period-copy"><span class="fw-rest-session-label">${esc(row.session)}</span><h3>${esc(row.name)}</h3><p>Prescribed recovery <strong>${number(row.seconds)} seconds</strong></p></div><div class="fw-rest-period-controls"><button class="btn btn-secondary" type="button" data-rest-timer="${Math.min(3600,row.seconds)}">Start rest</button><span data-rest-display role="status" aria-live="polite">Timer ready · ${Math.floor(row.seconds/60)}:${String(row.seconds%60).padStart(2,'0')}</span></div></article>`).join('')}</div>`;
  }

  function renderPerformanceTracker(){
    const root=$('exercisePerformanceTracker');
    const data=state.performanceTracker;
    if(!root||!data)return;
    renderDailyAiWorkout();
    renderRestPeriods();
    const program=data.program;
    if(!program||!Array.isArray(program.sessions)||!program.sessions.length){
      root.innerHTML='<div class="empty-state">No catalog-linked AI workout is currently published. Generate a personalized AI program first, then return here to record exercise performance.</div>';
      return;
    }
    const logs=Array.isArray(data.recentLogs)?data.recentLogs:[];
    const evidence=data.progressEvidence||{};
    // Estimate session time from prescribed sets, rep work, and inter-set rest.
    // This is a planning estimate, not a measured workout duration.
    const estimateSessionMinutes = session => {
      const exercises = Array.isArray(session.exercises) ? session.exercises : [];
      const seconds = exercises.reduce((total, exercise) => {
        const sets = Math.max(1, Number.parseInt(exercise.planned_sets, 10) || 1);
        const rest = Math.max(0, Number(exercise.rest_seconds) || 0);
        const repsText = String(exercise.planned_reps || '');
        const repMatch = repsText.match(/\\d+/);
        const reps = repMatch ? Math.min(60, Math.max(1, Number(repMatch[0]))) : 10;
        const workPerSet = Math.max(20, Math.min(90, reps * 3));
        return total + (sets * workPerSet) + (Math.max(0, sets - 1) * rest);
      }, 0);
      return Math.max(1, Math.ceil(seconds / 60));
    };
    const sessionEstimates = program.sessions.map(estimateSessionMinutes);
    const totalEstimatedMinutes = sessionEstimates.reduce((sum, value) => sum + value, 0);
    const sessionsHtml=program.sessions.map((session,sessionIndex)=>{
      const exerciseHtml=(session.exercises||[]).map((exercise,exerciseIndex)=>{
        const matchingLogs=logs.filter(log=>String(log.catalog_id)===String(exercise.catalog_id)).slice(0,3);
        const historyHtml=matchingLogs.length?`<div class="v4-performance-history"><strong>Recent entries for this exercise</strong>${matchingLogs.map(log=>{
          const status=log.completion_status==='completed'?'Completed':log.completion_status==='partial'?'Partially completed':'Skipped';
          const metrics=[log.actual_sets?`${number(log.actual_sets)} sets`:'',log.actual_reps?`${esc(log.actual_reps)} reps`:'',log.weight_kg!==null?`${number(log.weight_kg,1)} kg`:'',log.effort?`${esc(log.effort)} effort`: ''].filter(Boolean).join(' · ');
          return `<div class="v4-performance-history-row"><span>${dateLabel(log.log_date)} · ${esc(status)}</span><small>${metrics||'No completed set details recorded'}</small></div>`;
        }).join('')}</div>`:'<div class="v4-performance-history-empty">No performance entries for this exercise yet.</div>';
        const demo=window.FitWellExerciseDemo?`<details class="fw-plan-demo-details"><summary>Watch demonstration and review proper form</summary>${window.FitWellExerciseDemo.renderSingleExercise(exercise.name,{sets:exercise.planned_sets,reps:exercise.planned_reps,rest:exercise.rest_seconds},`v4-perf-${program.id}-${sessionIndex}-${exerciseIndex}`)}</details>`:'';
        return `<article class="v4-performance-exercise">
          <div class="v4-performance-exercise-head"><div><span class="v4-performance-kicker">EXERCISE ${exerciseIndex+1}</span><h3>${esc(exercise.name)}</h3><p>${esc(exercise.planned_sets)} sets · ${esc(exercise.planned_reps)}${exercise.rest_seconds!==null&&exercise.rest_seconds!==undefined?` · ${number(exercise.rest_seconds)} sec rest`:''}</p></div><span class="v4-performance-catalog-tag">Catalog matched</span></div>
          ${demo}
          <details class="v4-performance-log-details"><summary>Log actual performance</summary>
            <form class="v4-performance-form" data-performance-form>
              <input type="hidden" name="source_insight_id" value="${esc(program.id)}">
              <input type="hidden" name="catalog_id" value="${esc(exercise.catalog_id)}">
              <input type="hidden" name="session_label" value="${esc(session.label)}">
              <div class="v4-performance-fields">
                <label>Date<input type="date" name="log_date" value="${localDateInputValue()}" required></label>
                <label>Completion status<select name="completion_status" required><option value="completed">Completed</option><option value="partial">Partially completed</option><option value="skipped">Skipped</option></select></label>
                <label>Actual sets<input type="number" name="actual_sets" min="1" max="30" placeholder="e.g. 3"></label>
                <label>Actual reps<input type="text" name="actual_reps" maxlength="50" placeholder="e.g. 12, 12, 10"></label>
                <label>Weight (kg)<input type="number" name="weight_kg" min="0" max="1000" step="0.1" placeholder="Optional"></label>
                <label>How did it feel?<select name="effort"><option value="">Not specified</option><option value="easy">Easy</option><option value="moderate">Moderate</option><option value="hard">Hard</option></select></label>
                <label class="v4-performance-notes">Notes (optional)<input type="text" name="notes" maxlength="500" placeholder="Short note about this exercise"></label>
              </div>
              <div class="v4-performance-form-footer"><p class="form-help">Enter only what you actually completed. Skipped exercises are recorded as skipped, not completed.</p><button class="btn btn-primary" type="submit">Save performance</button></div>
              <div class="form-status" data-performance-status role="status" aria-live="polite"></div>
            </form>
          </details>
          ${historyHtml}
        </article>`;
      }).join('');
      return `<section class="v4-performance-session"><div class="v4-performance-session-head"><div><span class="v4-performance-kicker">AI WORKOUT SESSION ${sessionIndex+1}</span><h3>${esc(session.label)}</h3></div><span class="v4-performance-session-count">${(session.exercises||[]).length} exercises · ~${number(sessionEstimates[sessionIndex])} min</span></div><div class="v4-performance-exercise-list">${exerciseHtml}</div></section>`;
    }).join('');
    root.innerHTML=`<div class="v4-performance-summary"><div><strong>${esc(program.title||'Your AI workout')}</strong><p>Estimated total workout time: <strong>about ${number(totalEstimatedMinutes)} minutes</strong>. ${number(evidence.entries||0)} performance entries across ${number(evidence.dates||0)} dates · ${number(evidence.progressionReadyExercises||0)} exercises have repeated easy/moderate completion records.</p></div><span class="v4-performance-evidence ${evidence.readyForWorkoutReview?'ready':'building'}">${evidence.readyForWorkoutReview?'Ready for review':'More logs needed'}</span></div><p class="v4-performance-evidence-note">Workout duration is an estimate based on prescribed sets, repetitions, and rest periods. Actual time may vary. ${esc(evidence.message||'Record exercise results across more than one date so FitWell can evaluate patterns.')}</p>${sessionsHtml}<div class="v4-performance-safety-note"><strong>How V4 uses your records:</strong> FitWell compares repeated results for the same exercise. One easy workout does not trigger an increase. Repeated hard, partial, or skipped entries prevent automatic workload increases. AI reviews are still user-initiated.</div>`;
    if(window.FitWellExerciseDemo)window.FitWellExerciseDemo.hydrate(root);
  }

  async function loadPerformanceTracker(){
    const root=$('exercisePerformanceTracker');
    if(!root)return;
    root.innerHTML='<div class="empty-state">Loading your current AI workout and recent performance…</div>';
    try{
      state.performanceTracker=await request(`${API}exercise_performance.php`);
      if(state.performanceTracker.csrfToken)state.csrf=state.performanceTracker.csrfToken;
      renderPerformanceTracker();
    }catch(error){
      root.innerHTML=`<div class="empty-state">${esc(error.message||'Could not load the exercise-performance tracker.')}</div>`;
      const restRoot=$('workoutRestPeriods');if(restRoot)restRoot.innerHTML='<div class="empty-state">Could not load prescribed rest periods. Please refresh the Workouts page.</div>';
    }
  }

  function dailyStatusLabel(value){
    return ({completed:'Completed',partial:'Partially completed',missed:'Missed',rest_day:'Rest day',not_scheduled:'Not scheduled',on_track:'Mostly on track',partly:'Partly followed',not_tracked:'Not tracked',low:'Low energy',normal:'Normal energy',high:'High energy',fine:'Feeling okay',mild_soreness:'Mild soreness',high_soreness:'Very sore',unwell:'Feeling unwell',busy:'Busy / schedule',low_energy:'Low energy',soreness:'Soreness',no_equipment:'No equipment',forgot:'Forgot / ran out of time',other:'Other',not_applicable:'Not applicable'})[String(value||'')]||String(value||'Not recorded').replaceAll('_',' ');
  }
  function renderDailyCheckin(){
    const data=state.dailyCheckin;
    if(!data)return;
    const today=data.today||null;
    const form=$('dailyCheckinForm');
    const todayDate=data.todayDate||localDateInputValue();
    const dateNode=$('dailyCheckinDate');
    if(dateNode)dateNode.textContent=`Today · ${dateLabel(todayDate)}`;

    if(form && form.dataset.dirty!=='1'){
      const defaults={workout_status:'',miss_reason:'not_applicable',nutrition_status:'',hydration_status:'',energy_level:'',recovery_status:''};
      const values=today?today:defaults;
      Object.entries(values).forEach(([key,value])=>{if(form.elements[key])form.elements[key].value=value??'';});
      form.dataset.savedId=today?String(today.id):'';
      const reason=form.elements['miss_reason'];
      if(reason)reason.required=String(values.workout_status||'')==='missed';
    }

    const overviewMessage=$('dailyCheckinOverviewMessage');
    const overviewStatus=$('dailyCheckinOverviewStatus');
    const overviewTitle=$('dailyCheckinOverviewTitle');
    if(today){
      if(overviewTitle)overviewTitle.textContent="Today's update saved";
      if(overviewMessage)overviewMessage.textContent='Your check-in is recorded. FitWell looks at patterns, not perfection—one missed or partial day will not change your program.';
      if(overviewStatus)overviewStatus.innerHTML=`<span class="daily-status-pill">Workout: ${esc(dailyStatusLabel(today.workout_status))}</span><span class="daily-status-pill">Nutrition: ${esc(dailyStatusLabel(today.nutrition_status))}</span><span class="daily-status-pill">Hydration: ${esc(dailyStatusLabel(today.hydration_status))}</span>`;
    }else{
      if(overviewTitle)overviewTitle.textContent='Daily check-in';
      if(overviewMessage)overviewMessage.textContent='A quick check-in helps FitWell understand how the day went. Missing a goal is information, not failure.';
      if(overviewStatus)overviewStatus.textContent='No update saved for today yet.';
    }

    const guidanceRoot=$('dailyCheckinGuidance');
    const guidance=data.guidance;
    if(guidanceRoot){
      if(!today||!guidance){guidanceRoot.innerHTML='<div class="daily-guidance-empty">Save today’s check-in to see a practical next step. FitWell will not automatically change or double your workout.</div>';}
      else{
        const cards=[['workout','Workout'],['nutrition','Nutrition'],['hydration','Hydration']].map(([key,label])=>{
          const item=guidance[key]||{};
          const tone=['positive','steady','recovery'].includes(item.tone)?item.tone:'neutral';
          return `<article class="daily-guidance-card ${tone}"><span>${label}</span><strong>${esc(item.title||'Check-in saved')}</strong><p>${esc(item.message||'Continue at a comfortable pace.')}</p></article>`;
        }).join('');
        const pattern=guidance.pattern||{};
        guidanceRoot.innerHTML=`<div class="daily-guidance-grid">${cards}</div>${pattern.has_pattern?`<div class="daily-pattern-note"><strong>Routine pattern noticed</strong><p>${esc(pattern.message||'Your routine may need a practical adjustment.')}</p></div>`:`<p class="daily-pattern-note muted">${esc(pattern.message||'FitWell looks for patterns over time, not one imperfect day.')}</p>`}`;
      }
    }
    const reviewButton=$('dailyCheckinReviewBtn');
    if(reviewButton)reviewButton.classList.toggle('hidden',!(guidance&&guidance.pattern&&guidance.pattern.has_pattern));

    const weekly=$('dailyCheckinWeekly');
    const summary=data.summary||{};
    if(weekly)weekly.innerHTML=`<div class="daily-checkin-weekly-head"><strong>Last 7 days</strong><span>${number(summary.checkins||0)} check-ins recorded</span></div><div class="daily-checkin-weekly-stats"><span><strong>${number(summary.completed_workouts||0)}</strong> completed</span><span><strong>${number(summary.partial_or_missed_workouts||0)}</strong> partial / missed</span><span><strong>${number(summary.rest_days||0)}</strong> rest days</span></div>`;

    const history=$('dailyCheckinHistory');
    const recent=Array.isArray(data.recent)?data.recent:[];
    if(history){
      history.innerHTML=recent.length?`<div class="daily-checkin-history-head"><strong>Recent daily updates</strong><small>Last ${recent.length} recorded day(s)</small></div>${recent.map(row=>`<div class="daily-checkin-history-row"><time>${dateLabel(row.checkin_date)}</time><span>${esc(dailyStatusLabel(row.workout_status))}</span><small>Nutrition ${esc(dailyStatusLabel(row.nutrition_status))} · Hydration ${esc(dailyStatusLabel(row.hydration_status))}</small></div>`).join('')}`:'';
    }
  }
  async function loadDailyCheckin(){
    if(!$('dailyCheckinForm')&&!$('dailyCheckinOverviewStatus'))return;
    try{
      state.dailyCheckin=await request(`${API}daily_checkin.php`);
      if(state.dailyCheckin.csrfToken)state.csrf=state.dailyCheckin.csrfToken;
      renderDailyCheckin();
    }catch(error){
      const status=$('dailyCheckinStatus');
      if(status){status.textContent=error.message||'Could not load today’s check-in.';status.classList.add('error');}
      const overview=$('dailyCheckinOverviewStatus');
      if(overview)overview.textContent='Daily check-in is temporarily unavailable.';
    }
  }
  const dailyCheckinForm=$('dailyCheckinForm');
  if(dailyCheckinForm){
    dailyCheckinForm.addEventListener('input',()=>{dailyCheckinForm.dataset.dirty='1';});
    dailyCheckinForm.addEventListener('change',event=>{
      dailyCheckinForm.dataset.dirty='1';
      if(event.target&&event.target.name==='workout_status'){
        const reason=dailyCheckinForm.elements['miss_reason'];
        const needsReason=['missed','partial'].includes(event.target.value);
        if(reason){reason.required=event.target.value==='missed';if(!needsReason)reason.value='not_applicable';}
      }
    });
    dailyCheckinForm.addEventListener('submit',async event=>{
      event.preventDefault();
      const button=$('saveDailyCheckinBtn');
      const oldText=button.textContent;
      button.disabled=true;button.textContent='Saving update…';
      setStatus('dailyCheckinFormStatus','');setStatus('dailyCheckinStatus','');
      try{
        const result=await request(`${API}daily_checkin.php`,{method:'POST',body:new FormData(dailyCheckinForm),headers:{'X-CSRF-Token':state.csrf}});
        state.dailyCheckin=result;
        dailyCheckinForm.dataset.dirty='';
        renderDailyCheckin();
        setStatus('dailyCheckinStatus',result.message||'Daily check-in saved.');
        toast(result.message||'Daily check-in saved.');
      }catch(error){
        setStatus('dailyCheckinFormStatus',error.message||'Could not save today’s check-in.',true);
      }finally{button.disabled=false;button.textContent=oldText;}
    });
  }
  function renderMeals(){
    const meals=(state.data.meals||[]).map(i=>({...i,_kind:'meal',_date:i.logged_at}));
    const water=(state.data.waterLogs||[]).map(i=>({...i,_kind:'water',_date:i.consumed_at}));
    const items=[...meals,...water].sort((a,b)=>new Date(String(b._date).replace(' ','T'))-new Date(String(a._date).replace(' ','T')));
    const el=$('nutritionHistory');
    if(!el)return;
    if(!items.length){el.innerHTML='<div class="empty-state">No meals or water intake recorded yet. Add an entry to start your journal.</div>';return;}
    el.innerHTML=items.slice(0,12).map(i=>i._kind==='water'
      ? `<div class="list-item"><div class="list-item-head"><div><h3>Water intake</h3><p>Hydration · ${dateTimeLabel(i.consumed_at)}</p></div><span class="tag">${number(i.amount_ml)} ml</span></div></div>`
      : `<div class="list-item"><div class="list-item-head"><div><h3>${esc(i.food_name)}</h3><p>${esc(i.meal_type)} · ${dateTimeLabel(i.logged_at)}${i.serving_size?` · ${esc(i.serving_size)}`:''}</p></div><span class="tag">${i.calories!==null?`${number(i.calories)} kcal`:'Meal'}</span></div><div class="item-metrics">${i.protein_g!==null?`<span>Protein ${number(i.protein_g,1)} g</span>`:''}${i.carbohydrates_g!==null?`<span>Carbs ${number(i.carbohydrates_g,1)} g</span>`:''}${i.fats_g!==null?`<span>Fats ${number(i.fats_g,1)} g</span>`:''}</div></div>`
    ).join('');
  }
  async function loadNutritionHistory(){
    const root=$('nutritionHistory'); if(!root)return;
    const from=$('nutritionHistoryFrom')?.value||'';
    const to=$('nutritionHistoryTo')?.value||'';
    root.innerHTML='<div class="empty-state">Loading nutrition history…</div>';
    try{
      const params=new URLSearchParams(); if(from)params.set('from',from); if(to)params.set('to',to);
      const result=await request(`${API}nutrition_history.php?${params.toString()}`);
      const entries=Array.isArray(result.entries)?result.entries:[];
      $('nutritionHistoryResult').textContent=`${number(result.total)} record(s) from ${dateLabel(result.from)} to ${dateLabel(result.to)}.`;
      if(!entries.length){root.innerHTML='<div class="empty-state">No nutrition or hydration records found for this date range.</div>';return;}
      root.innerHTML=entries.map(i=>i.entry_type==='water'
        ? `<div class="list-item"><div class="list-item-head"><div><h3>Water intake</h3><p>Hydration · ${dateTimeLabel(i.entry_date)}</p></div><span class="tag">${number(i.amount_ml)} ml</span></div></div>`
        : `<div class="list-item"><div class="list-item-head"><div><h3>${esc(i.title)}</h3><p>${esc(i.category)} · ${dateTimeLabel(i.entry_date)}${i.serving_size?` · ${esc(i.serving_size)}`:''}</p></div><span class="tag">${i.calories!==null?`${number(i.calories)} kcal`:'Meal'}</span></div><div class="item-metrics">${i.protein_g!==null?`<span>Protein ${number(i.protein_g,1)} g</span>`:''}${i.carbohydrates_g!==null?`<span>Carbs ${number(i.carbohydrates_g,1)} g</span>`:''}${i.fats_g!==null?`<span>Fats ${number(i.fats_g,1)} g</span>`:''}</div></div>`
      ).join('');
    }catch(error){root.innerHTML=`<div class="empty-state">${esc(error.message||'Could not load nutrition history.')}</div>`;}
  }
  function renderProgress(){const items=state.data.progress||[];const el=$('progressHistory');if(!items.length){el.innerHTML='<div class="empty-state">No progress records yet. Save a measurement to build your history.</div>';return;}el.innerHTML=items.map(i=>`<div class="list-item"><div class="list-item-head"><h3>${dateLabel(i.recorded_on)}</h3><span class="item-date">Progress record</span></div><div class="item-metrics">${i.weight_kg!==null?`<span>Weight ${number(i.weight_kg,1)} kg</span>`:''}${i.body_fat_percent!==null?`<span>Body fat ${number(i.body_fat_percent,1)}%</span>`:''}${i.waist_cm!==null?`<span>Waist ${number(i.waist_cm,1)} cm</span>`:''}${i.hip_cm!==null?`<span>Hip ${number(i.hip_cm,1)} cm</span>`:''}${i.chest_cm!==null?`<span>Chest ${number(i.chest_cm,1)} cm</span>`:''}</div>${i.notes?`<p style="margin-top:8px">${esc(i.notes)}</p>`:''}</div>`).join('');}

  function progressSvgChart(rows, key, label, unit) {
    const points=rows.filter(r=>r[key]!==null && r[key]!==undefined && Number.isFinite(Number(r[key])));
    if(!points.length)return '<div class="empty-state">No recorded '+esc(label.toLowerCase())+' data in this period yet.</div>';
    const values=points.map(r=>Number(r[key]));
    const min=Math.min(...values), max=Math.max(...values), span=(max-min)||1;
    const w=560,h=190,pad=30;
    const coords=points.map((r,i)=>({x:pad+(points.length===1?(w-pad*2)/2:i*(w-pad*2)/(points.length-1)),y:h-pad-((Number(r[key])-min)/span)*(h-pad*2),v:Number(r[key]),d:String(r.recorded_on).slice(5)}));
    const path=coords.map((p,i)=>(i?'L':'M')+p.x.toFixed(1)+','+p.y.toFixed(1)).join(' ');
    return `<svg viewBox="0 0 ${w} ${h}" role="img" aria-label="${esc(label)} chart"><line x1="${pad}" y1="${h-pad}" x2="${w-pad}" y2="${h-pad}" stroke="currentColor" opacity=".18"/><path d="${path}" fill="none" stroke="#10b981" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>${coords.map(p=>`<circle cx="${p.x}" cy="${p.y}" r="4" fill="#10b981"><title>${esc(p.d)}: ${number(p.v,1)} ${esc(unit)}</title></circle>`).join('')}<text x="${pad}" y="16" fill="currentColor" font-size="11">${number(max,1)} ${esc(unit)}</text><text x="${pad}" y="${h-5}" fill="currentColor" font-size="11">${number(min,1)} ${esc(unit)}</text>${coords.filter((p,i)=>i===0||i===coords.length-1||coords.length<5).map(p=>`<text x="${p.x}" y="${h-10}" text-anchor="middle" fill="currentColor" font-size="10">${esc(p.d)}</text>`).join('')}</svg>`;
  }
  async function loadProgressReport(){
    const period=$('progressReportPeriod')?.value||'weekly';
    const summary=$('progressReportSummary'), weight=$('progressWeightChart'), measure=$('progressMeasurementChart');
    if(!summary||!weight||!measure)return;
    summary.innerHTML='<div class="empty-state">Loading report…</div>';
    try{
      const r=await request(`${API}progress_report.php?period=${encodeURIComponent(period)}`);
      const w=r.workouts||{}, n=r.nutrition||{}, h=r.hydration||{}, c=r.checkins||{};
      summary.innerHTML=`<div class="progress-report-stat"><strong>${number(w.days||0)}</strong><span>Workout days</span></div><div class="progress-report-stat"><strong>${number(w.minutes||0)} min</strong><span>Workout minutes</span></div><div class="progress-report-stat"><strong>${number(n.days||0)}</strong><span>Meal-log days</span></div><div class="progress-report-stat"><strong>${number(h.ml||0)} ml</strong><span>Water recorded</span></div><div class="progress-report-stat"><strong>${number(c.workout_completed||0)}</strong><span>Completed check-ins</span></div>`;
      weight.innerHTML=progressSvgChart(r.progress||[],'weight_kg','Weight','kg');
      const measurements=(r.progress||[]).filter(x=>x.waist_cm!==null||x.hip_cm!==null||x.chest_cm!==null);
      if(!measurements.length){measure.innerHTML='<div class="empty-state">No waist, hip, or chest measurements recorded in this period.</div>';}
      else {measure.innerHTML=`<div class="progress-measurement-legend"><span>Waist</span><span>Hip</span><span>Chest</span></div>`+['waist_cm','hip_cm','chest_cm'].map(k=>`<div class="progress-measurement-row"><span>${k.replace('_cm','').replace(/^./,c=>c.toUpperCase())}</span><strong>${measurements.filter(x=>x[k]!==null).length?number(measurements.filter(x=>x[k]!==null).slice(-1)[0][k],1)+' cm':'No records'}</strong></div>`).join('')+`<small>Latest recorded measurement in selected period</small>`;}
    }catch(e){summary.innerHTML=`<div class="empty-state">${esc(e.message||'Could not load report.')}</div>`;weight.innerHTML='';measure.innerHTML='';}
  }
  $('progressReportPeriod')?.addEventListener('change',loadProgressReport);
  function insightVisual(type){
    const key=String(type||'').toLowerCase();
    if(key.includes('nutrition')||key.includes('meal')) return {image:'nutrition.webp',label:'Nutrition guidance',alt:'Illustration of a balanced meal bowl',tone:'nutrition'};
    if(key.includes('hydration')||key.includes('water')) return {image:'hydration.webp',label:'Hydration guidance',alt:'Illustration of a water glass and reusable bottle',tone:'hydration'};
    if(key.includes('progress')||key.includes('plateau')||key.includes('prediction')) return {image:'progress.webp',label:'Progress insight',alt:'Illustration of a fitness progress chart',tone:'progress'};
    return {image:'workout.webp',label:'Workout recommendation',alt:'Illustration of a person performing a goblet squat',tone:'workout'};
  }
  function insightExcerpt(value, limit=285){
    const text=String(value||'').trim();
    if(text.length<=limit) return {short:text,full:false};
    let short=text.slice(0,limit).replace(/\s+\S*$/,'');
    return {short:`${short}…`,full:true};
  }
  function renderInsightCard(item){
    const visual=insightVisual(item.insight_type);
    const content=String(item.content||'').trim();
    const excerpt=insightExcerpt(content);
    const fullContent=excerpt.full
      ? `<details class="ai-insight-details"><summary>Read full AI recommendation</summary><div class="ai-insight-full-text">${esc(content)}</div></details>`
      : '';
    const exerciseGuides = visual.tone === 'workout' && window.FitWellExerciseDemo
      ? window.FitWellExerciseDemo.renderRecommendationGuides(content, `insight-${item.id || item.created_at || 'workout'}`)
      : '';
    return `<article class="insight-card ai-insight-visual-card ai-insight-${visual.tone}">
      <div class="ai-insight-image-wrap"><img src="../assets/ai-recommendations/${visual.image}" alt="${esc(visual.alt)}" loading="lazy"><span class="ai-insight-image-note">Illustrative visual</span></div>
      <div class="ai-insight-card-body">
        <div class="ai-insight-meta"><span class="insight-type">${esc(visual.label)}</span><span class="ai-insight-origin">AI generated</span></div>
        <h3>${esc(item.title||visual.label)}</h3>
        <p class="ai-insight-excerpt">${esc(excerpt.short)}</p>
        ${exerciseGuides}
        ${fullContent}
        <div class="ai-insight-footer"><time>${dateTimeLabel(item.created_at)}</time><span>Personalized guidance</span></div>
      </div>
    </article>`;
  }
  function renderInsights(){
    const items=state.data.insights||[];
    const el=$('insightList');
    const notice=$('aiPendingReviewNotice');
    if(notice){
      notice.classList.remove('hidden');
      notice.innerHTML='<strong>Your AI recommendations are available immediately.</strong><p>Your assigned verified coach can optionally edit a recommendation if it is not suitable. Coach review is not required for publication. AI recommendations never create or modify your workout, meal, or water logs.</p>';
    }
    if(!items.length){
      el.innerHTML='<div class="empty-state panel">No AI insights yet. Save some fitness records, review the data-sharing notice above, and generate your first insight.</div>';
      return;
    }
    el.innerHTML=items.map(renderInsightCard).join('');
    if (window.FitWellExerciseDemo) window.FitWellExerciseDemo.hydrate(el);
  }
  function renderInsightSummaryResult(summary){
    const root=$('aiInsightSummaryResult');
    if(!root||!summary)return;
    const positive=Array.isArray(summary.positive_signals)?summary.positive_signals:[];
    const areas=Array.isArray(summary.areas_to_review)?summary.areas_to_review:[];
    const steps=Array.isArray(summary.next_steps)?summary.next_steps:[];
    const limits=Array.isArray(summary.data_limitations)?summary.data_limitations:[];
    const list=(items)=>items.length?`<ul>${items.map(item=>`<li>${esc(item)}</li>`).join('')}</ul>`:'<p class="ai-insight-summary-muted">No additional points were identified from the available records.</p>';
    root.innerHTML=`<article class="ai-insight-summary-output">
      <div class="ai-insight-summary-output-head"><span class="insight-type">Latest AI insight summary</span><span class="ai-insight-origin">Saved to AI insights</span></div>
      <p class="ai-insight-summary-overview">${esc(summary.overall_summary||'')}</p>
      <div class="ai-insight-summary-columns">
        <section><h3>Positive signals</h3>${list(positive)}</section>
        <section><h3>Suggested next steps</h3>${list(steps)}</section>
      </div>
      ${areas.length?`<section class="ai-insight-summary-areas"><h3>Areas to review</h3>${areas.map(item=>`<article class="ai-insight-summary-area"><strong>${esc(item.area||'Area')}</strong><p>${esc(item.observation||'')}</p><small>Suggested action: ${esc(item.suggested_action||'')}</small></article>`).join('')}</section>`:''}
      ${limits.length?`<section class="ai-insight-summary-limitations"><h3>Data limitations</h3>${list(limits)}</section>`:''}
      <p class="ai-insight-summary-disclaimer">Informational only. Missing records do not prove that an activity did not happen. This is not medical advice.</p>
    </article>`;
  }
  function renderProgressAnalyzerReadiness(readiness) {
    const root = $('progressAnalyzerReadiness');
    if (!root) return;
    const items = [
      { label: 'Weight records', value: `${number(readiness.weightRecords)} entries`, note: readiness.weightTrendReady ? `Trend window: ${number(readiness.weightSpanDays)} days` : '3 records across 14 days needed for a weight trend' },
      { label: 'Workout activity', value: `${number(readiness.workoutEntries)} logs`, note: `${number(readiness.workoutDays)} distinct workout days in the last 30 days` },
      { label: 'Exercise performance', value: `${number(readiness.exercisePerformanceEntries)} entries`, note: `${number(readiness.exercisePerformanceDays)} distinct dates in the last 60 days` },
      { label: 'Nutrition tracking', value: `${number(readiness.nutritionEntries)} entries`, note: `${number(readiness.nutritionLogDays)} logged days in the last 30 days` },
      { label: 'Daily check-ins', value: `${number(readiness.dailyCheckins)} check-ins`, note: 'Self-reported workout, nutrition and hydration statuses' }
    ];
    root.innerHTML = items.map(item => `<div class="progress-readiness-item"><span>${esc(item.label)}</span><strong>${esc(item.value)}</strong><small>${esc(item.note)}</small></div>`).join('');
  }

  function renderProgressAnalysis(item) {
    const root = $('progressAnalysisResult');
    if (!root) return;
    if (!item || !item.content) {
      root.innerHTML = '<div class="empty-state">No AI progress analysis yet. Confirm the data-sharing notice and analyze your available records.</div>';
      return;
    }
    root.innerHTML = `<article class="progress-analysis-card"><div class="progress-analysis-card-head"><div><span class="insight-type">Latest analysis</span><h3>${esc(item.title || 'AI Progress Analysis')}</h3></div><time>${dateTimeLabel(item.created_at || item.createdAt)}</time></div><div class="progress-analysis-content">${esc(item.content)}</div></article>`;
  }

  async function loadProgressAnalysis() {
    const button = $('analyzeProgressBtn');
    const resultRoot = $('progressAnalysisResult');
    if (!resultRoot) return;
    try {
      const result = await request(`${API}analyze_progress.php`);
      renderProgressAnalyzerReadiness(result.readiness || {});
      renderProgressAnalysis(result.latestAnalysis || null);
      if (button) button.disabled = !(result.readiness && result.readiness.hasAnyRecords);
      if (button && !button.disabled) button.textContent = 'Analyze my progress';
      if (button && button.disabled) button.textContent = 'Add records to begin';
    } catch (error) {
      resultRoot.innerHTML = `<div class="empty-state">${esc(error.message || 'Could not load progress analysis.')}</div>`;
      if (button) { button.disabled = true; button.textContent = 'Analyzer unavailable'; }
    }
  }

  function renderPlateauReadiness(assessment) {
    const root = $('plateauDetectionReadiness');
    if (!root) return;
    const r = assessment.readiness || {};
    const items = [
      { label: 'Weight history', value: `${number(r.weightRecords)} readings`, note: `${number(r.weightSpanDays)} days covered · ${r.weightReady ? 'eligible for goal-relevant review' : 'requires 4 dates across 28 days and a weight-change goal'}` },
      { label: 'Exercise performance', value: `${number(r.exercisePerformanceEntries)} entries`, note: `${number(r.exerciseComparisonsReady)} exercise comparisons ready · completed entries only` },
      { label: 'Saved fitness goal', value: assessment.goal || 'Not set', note: `Assessment focus: ${String(assessment.goalType || 'general').replaceAll('_', ' ')}` }
    ];
    root.innerHTML = items.map(item => `<div class="progress-readiness-item"><span>${esc(item.label)}</span><strong>${esc(item.value)}</strong><small>${esc(item.note)}</small></div>`).join('');
  }

  function renderPlateauResult(item, assessment) {
    const root = $('plateauDetectionResult');
    if (!root) return;
    if (item && item.content) {
      root.innerHTML = `<article class="progress-analysis-card"><div class="progress-analysis-card-head"><div><span class="insight-type">Latest plateau review</span><h3>${esc(item.title || 'AI Plateau Detection')}</h3></div><time>${dateTimeLabel(item.created_at || item.createdAt)}</time></div><div class="progress-analysis-content">${esc(item.content)}</div></article>`;
      return;
    }
    const requirements = assessment && assessment.requirements ? assessment.requirements : {};
    const message = assessment && assessment.localMessage ? assessment.localMessage : 'Continue recording dated measurements and completed exercise results to build comparable history.';
    root.innerHTML = `<article class="progress-analysis-card plateau-local-result"><div class="progress-analysis-card-head"><div><span class="insight-type">Current data readiness</span><h3>Plateau assessment: Not assessed</h3></div></div><p>${esc(message)}</p><div class="plateau-requirements"><div><strong>Weight history</strong><span>${esc(requirements.weight || 'Record weight consistently on different dates.')}</span></div><div><strong>Exercise history</strong><span>${esc(requirements.exercise || 'Record the same exercise consistently, including completed sets and reps.')}</span></div></div></article>`;
  }

  async function loadPlateauDetection() {
    const button = $('detectPlateauBtn');
    const resultRoot = $('plateauDetectionResult');
    if (!resultRoot) return;
    try {
      const result = await request(`${API}detect_plateau.php`);
      renderPlateauReadiness(result.assessment || {});
      renderPlateauResult(result.latestAlert || null, result.assessment || {});
      const r = (result.assessment && result.assessment.readiness) || {};
      const hasRecords = Number(r.weightRecords || 0) > 0 || Number(r.exercisePerformanceEntries || 0) > 0;
      if (button) {
        button.disabled = !hasRecords;
        button.textContent = hasRecords ? 'Check for a possible plateau' : 'Add records to begin';
      }
    } catch (error) {
      resultRoot.innerHTML = `<div class="empty-state">${esc(error.message || 'Could not load plateau assessment.')}</div>`;
      if (button) { button.disabled = true; button.textContent = 'Detection unavailable'; }
    }
  }

  function renderPredictionReadiness(forecast) {
    const root = $('predictiveAnalyticsReadiness');
    if (!root) return;
    const r = forecast.readiness || {};
    const items = [
      { label: 'Weight history', value: `${number(r.weightRecords)} readings`, note: `${number(r.weightSpanDays)} days covered · ${r.weightProjectionAvailable ? 'four-week estimate available' : 'requires 4 dates across 28 days and a stable trend'}` },
      { label: 'Exercise performance', value: `${number(r.exerciseComparisonsReady)} exercise trends`, note: r.exerciseTableAvailable ? 'Same-exercise completed entries only' : 'Exercise performance history is not available yet' },
      { label: 'Workout adherence', value: `${number(r.adherenceCheckinDates)} check-in dates`, note: `${number(r.adherenceSpanDays)} days covered · ${r.adherenceReady ? 'adherence trend available' : 'requires balanced early/recent check-in history'}` }
    ];
    root.innerHTML = items.map(item => `<div class="progress-readiness-item"><span>${esc(item.label)}</span><strong>${esc(item.value)}</strong><small>${esc(item.note)}</small></div>`).join('');
  }

  function renderPredictiveAnalytics(forecast, latestPrediction = null) {
    const root = $('predictiveAnalyticsResult');
    if (!root) return;
    if (latestPrediction && latestPrediction.content) {
      root.innerHTML = `<article class="progress-analysis-card"><div class="progress-analysis-card-head"><div><span class="insight-type">Latest predictive analysis</span><h3>${esc(latestPrediction.title || 'AI Predictive Analytics')}</h3></div><time>${dateTimeLabel(latestPrediction.created_at || latestPrediction.createdAt)}</time></div><div class="progress-analysis-content">${esc(latestPrediction.content)}</div></article>`;
      return;
    }
    const predictions = forecast.predictions || {};
    const weight = predictions.weight;
    const performance = Array.isArray(predictions.performance) ? predictions.performance : [];
    const adherence = predictions.adherence;
    const blocks = [];
    if (weight) {
      const projection = weight.projected_weight_4_weeks_kg === null ? 'Withheld because the dated readings vary too much.' : `Simple four-week continuation estimate: ${number(weight.projected_weight_4_weeks_kg, 2)} kg.`;
      const goal = weight.estimated_weeks_to_target === null ? 'No reliable target timeline is available.' : `Rough time to saved target at the observed rate: ${number(weight.estimated_weeks_to_target, 1)} weeks.`;
      blocks.push(`<div><strong>Weight trend</strong><span>${number(weight.weekly_change_kg, 2)} kg per week · ${number(weight.records)} readings across ${number(weight.span_days)} days.</span><small>${esc(projection)} ${esc(goal)}</small></div>`);
    }
    performance.forEach(item => {
      const projection = item.projected_score_4_weeks === null ? 'Projection withheld because the observations vary too much.' : `Four-week continuation estimate: ${number(item.projected_score_4_weeks, 2)} score points.`;
      blocks.push(`<div><strong>${esc(item.exercise)} performance</strong><span>${number(item.weekly_change_score, 2)} score points per week · ${number(item.records)} entries across ${number(item.span_days)} days.</span><small>${esc(projection)}</small></div>`);
    });
    if (adherence) {
      const change = adherence.change_percentage_points === null ? 'A period-to-period change is not available.' : `${number(adherence.change_percentage_points, 1)} percentage-point change (${String(adherence.direction).replaceAll('_', ' ')}).` ;
      blocks.push(`<div><strong>Workout adherence</strong><span>${number(adherence.overall_adherence_percent, 1)}% across ${number(adherence.scheduled_entries)} scheduled check-ins.</span><small>${esc(change)} Rest days and missing dates are excluded.</small></div>`);
    }
    const requirements = forecast.requirements || {};
    const requirementHtml = `<div class="prediction-requirements"><div><strong>Weight</strong><span>${esc(requirements.weight || '')}</span></div><div><strong>Exercise performance</strong><span>${esc(requirements.performance || '')}</span></div><div><strong>Adherence</strong><span>${esc(requirements.adherence || '')}</span></div></div>`;
    root.innerHTML = `<article class="progress-analysis-card predictive-local-result"><div class="progress-analysis-card-head"><div><span class="insight-type">Current prediction readiness</span><h3>${forecast.readiness && forecast.readiness.hasPredictionEvidence ? 'Trend estimates available' : 'Not enough data yet'}</h3></div></div><p>${esc(forecast.localMessage || 'Keep recording dated fitness activity to build comparable history.')}</p>${blocks.length ? `<div class="prediction-metrics">${blocks.join('')}</div>` : ''}${requirementHtml}<p class="prediction-disclaimer">These are cautious estimates from recorded history, not guarantees or medical advice.</p></article>`;
  }

  async function loadPredictiveAnalytics() {
    const button = $('generatePredictionsBtn');
    const resultRoot = $('predictiveAnalyticsResult');
    if (!resultRoot) return;
    try {
      const result = await request(`${API}predict_progress.php`);
      const forecast = result.forecast || {};
      renderPredictionReadiness(forecast);
      renderPredictiveAnalytics(forecast, result.latestPrediction || null);
      const ready = Boolean(forecast.readiness && forecast.readiness.hasPredictionEvidence);
      if (button) {
        button.disabled = !ready;
        button.textContent = ready ? 'Generate predictive insights' : 'Record more history first';
      }
    } catch (error) {
      resultRoot.innerHTML = `<div class="empty-state">${esc(error.message || 'Could not load predictive analytics.')}</div>`;
      if (button) { button.disabled = true; button.textContent = 'Predictions unavailable'; }
    }
  }

  function fillProfile(p,user={}){for(const key of ['fitness_goal','activity_level','available_equipment','preferred_workout_days','preferred_session_minutes','height_cm','current_weight_kg','target_weight_kg','training_experience','preferred_workout_time','dietary_preferences','food_allergies','work_activity_context']){const el=$(key);if(el)el.value=p[key]??'';} const workoutClock=$('preferred_workout_clock');if(workoutClock)workoutClock.value=p.preferred_workout_clock||'';const birth=$('birth_date');if(birth)birth.value=user.birthDate||'';const ageDisplay=$('age_display');if(ageDisplay)ageDisplay.value=user.age!=null?`${user.age} years old`:'';const recoveryField=$('birthDateRecoveryField');const recoveryInput=$('birth_date_recovery');if(recoveryField)recoveryField.classList.toggle('hidden',Boolean(user.birthDate));if(recoveryInput){recoveryInput.value=user.birthDate||'';recoveryInput.required=!user.birthDate;}const sex=$('sex');if(sex)sex.value=user.sex||''; }
  const birthRecoveryInput=$('birth_date_recovery');if(birthRecoveryInput){birthRecoveryInput.addEventListener('change',()=>{const hiddenBirth=$('birth_date');if(hiddenBirth)hiddenBirth.value=birthRecoveryInput.value;});}
  async function loadProgressPhotos(){
    const root=$('progressPhotoGallery'); if(!root)return;
    try{const result=await request(`${API}progress_photos.php`);const items=result.photos||[];
      if(!items.length){root.innerHTML='<div class="empty-state">No progress photos yet. Add your first photo above.</div>';return;}
      root.innerHTML=items.map(item=>`<article class="progress-photo-card"><a href="${esc(API+item.url)}" target="_blank" rel="noopener"><img src="${esc(API+item.url)}" alt="Progress photo dated ${esc(item.recorded_on)}" loading="lazy"></a><div class="progress-photo-meta"><strong>${dateLabel(item.recorded_on)}</strong>${item.caption?`<p>${esc(item.caption)}</p>`:''}<button type="button" class="btn btn-secondary progress-photo-delete" data-photo-delete="${Number(item.id)}">Delete</button></div></article>`).join('');
    }catch(error){root.innerHTML=`<div class="empty-state">${esc(error.message||'Could not load progress photos.')}</div>`;}
  }
  const photoForm=$('progressPhotoForm');
  if(photoForm){
    const dateInput=$('progressPhotoDate'); if(dateInput)dateInput.value=localDateInputValue();
    photoForm.addEventListener('submit',async event=>{event.preventDefault();const file=$('progressPhotoFile').files[0];if(!file)return;
      const button=$('saveProgressPhoto');button.disabled=true;button.textContent='Uploading…';setStatus('progressPhotoStatus','');
      try{const result=await request(`${API}progress_photo_upload.php`,{method:'POST',body:new FormData(photoForm),headers:{'X-CSRF-Token':state.csrf}});setStatus('progressPhotoStatus',result.message);toast(result.message);photoForm.reset();dateInput.value=localDateInputValue();await loadProgressPhotos();}
      catch(error){setStatus('progressPhotoStatus',error.message||'Could not upload photo.',true);}finally{button.disabled=false;button.textContent='Save progress photo';}
    });
  }
  const photoGallery=$('progressPhotoGallery');
  if(photoGallery){photoGallery.addEventListener('click',async event=>{const button=event.target.closest('[data-photo-delete]');if(!button)return;if(!window.confirm('Delete this progress photo? This cannot be undone.'))return;button.disabled=true;
    try{const body=new FormData();body.append('id',button.dataset.photoDelete);const result=await request(`${API}progress_photo_delete.php`,{method:'POST',body,headers:{'X-CSRF-Token':state.csrf}});toast(result.message||'Photo deleted.');await loadProgressPhotos();}
    catch(error){toast(error.message||'Could not delete photo.');button.disabled=false;}
  });}

  async function submitForm(formId, endpoint, statusId, successMessage){const form=$(formId);form.addEventListener('submit',async e=>{e.preventDefault();const btn=form.querySelector('button[type="submit"]');btn.disabled=true;const old=btn.textContent;btn.textContent='Saving…';setStatus(statusId,'');try{const result=await request(`${API}${endpoint}`,{method:'POST',body:new FormData(form),headers:{'X-CSRF-Token':state.csrf}});setStatus(statusId,result.message||successMessage);toast(result.message||successMessage);form.reset();if(formId==='workoutForm')$('workout_date').value=new Date().toISOString().slice(0,10);if(formId==='progressForm')$('recorded_on').value=new Date().toISOString().slice(0,10);await loadData();if(formId==='profileForm')selectSection('profile');if((formId==='progressForm'||formId==='workoutForm') && $('section-progress').classList.contains('active')){await loadProgressReport();await loadProgressAnalysis();await loadPlateauDetection();await loadPredictiveAnalytics();}}catch(err){setStatus(statusId,err.message||'Could not save this record.',true);}finally{btn.disabled=false;btn.textContent=old;}});}
  const performanceTrackerRoot=$('exercisePerformanceTracker');
  if(performanceTrackerRoot){
    performanceTrackerRoot.addEventListener('submit',async event=>{
      const form=event.target.closest('[data-performance-form]');
      if(!form)return;
      event.preventDefault();
      const button=form.querySelector('button[type="submit"]');
      const statusNode=form.querySelector('[data-performance-status]');
      const oldText=button.textContent;
      button.disabled=true;button.textContent='Saving…';
      if(statusNode)statusNode.textContent='';
      try{
        const result=await request(`${API}exercise_performance.php`,{
          method:'POST',body:new FormData(form),headers:{'X-CSRF-Token':state.csrf}
        });
        toast(result.message||'Exercise performance saved.');
        setStatus('exercisePerformanceStatus',result.message||'Exercise performance saved.');
        await loadPerformanceTracker();
        if($('section-progress').classList.contains('active')){await loadPlateauDetection();await loadPredictiveAnalytics();}
      }catch(error){
        if(statusNode){statusNode.textContent=error.message||'Could not save exercise performance.';statusNode.classList.add('error');}
        else setStatus('exercisePerformanceStatus',error.message||'Could not save exercise performance.',true);
      }finally{
        button.disabled=false;button.textContent=oldText;
      }
    });
  }
  $('refreshPerformanceTracker')?.addEventListener('click',loadPerformanceTracker);

  submitForm('profileForm','profile.php','profileStatus','Fitness profile saved.');
  submitForm('workoutForm','workouts.php','workoutStatus','Workout saved.');
  submitForm('nutritionForm','nutrition.php','nutritionStatus','Nutrition entry saved.');
  // Food catalog lookup: selecting a catalog item fills macros and scales them by serving quantity.
  (async()=>{
    const list=$('foodCatalogOptions');
    const foodInput=$('food_name');
    const quantityInput=$('foodQuantity');
    const status=$('foodCatalogStatus');
    if(!list||!foodInput)return;
    let foodMap=new Map();
    let selectedFood=null;
    const macroFields=[['calories','calories'],['protein_g','protein_g'],['carbohydrates_g','carbohydrates_g'],['fats_g','fats_g']];
    const quantity=()=>Math.max(0.25,Math.min(100,Number(quantityInput?.value||1)));
    const displayNumber=value=>Number.isFinite(Number(value))?String(Math.round(Number(value)*10)/10):'';
    const applySelectedFood=()=>{
      if(!selectedFood)return;
      const servings=quantity();
      $('serving_size').value=`${servings} × ${selectedFood.serving_size||'1 serving'}`;
      macroFields.forEach(([id,key])=>{
        const base=selectedFood[key];
        $(id).value=(base===null||base===undefined||base==='')?'':displayNumber(Number(base)*servings);
      });
      if(status)status.textContent=`${selectedFood.food_name} selected · values calculated from ${servings} catalog serving(s).`;
    };
    const clearStaleSelection=()=>{
      selectedFood=null;
      macroFields.forEach(([id])=>{const field=$(id);if(field)field.value='';});
      if(status)status.textContent='No exact catalog match. Choose a suggested food or enter nutrition values manually. Ask an administrator to add missing foods to the catalog.';
    };
    try{
      const result=await request(`${API}food_catalog.php`);
      const foods=Array.isArray(result.foods)?result.foods:[];
      foods.forEach(food=>foodMap.set(String(food.food_name||'').trim().toLocaleLowerCase(),food));
      list.innerHTML=foods.map(food=>{
        const option=document.createElement('option');
        option.value=food.food_name;
        const details=[food.serving_size,food.calories!==null&&food.calories!==undefined?`${Number(food.calories)} kcal`:null].filter(Boolean).join(' · ');
        option.label=details;
        return option.outerHTML;
      }).join('');
      if(status)status.textContent=foods.length?`${foods.length} active food(s) available. Select an exact suggestion to auto-fill nutrition.`:'The food catalog is empty. An administrator must add foods before automatic nutrition lookup is available.';
      const matchFood=()=>{
        const food=foodMap.get(foodInput.value.trim().toLocaleLowerCase());
        if(!food){clearStaleSelection();return;}
        selectedFood=food;
        applySelectedFood();
      };
      foodInput.addEventListener('change',matchFood);
      foodInput.addEventListener('input',()=>{
        const food=foodMap.get(foodInput.value.trim().toLocaleLowerCase());
        if(food){selectedFood=food;applySelectedFood();}
        else if(selectedFood){clearStaleSelection();}
      });
      quantityInput?.addEventListener('input',applySelectedFood);
      quantityInput?.addEventListener('change',applySelectedFood);
      $('nutritionForm')?.addEventListener('reset',()=>{
        selectedFood=null;
        window.setTimeout(()=>{
          if(status)status.textContent=foods.length?`${foods.length} active food(s) available. Select an exact suggestion to auto-fill nutrition.`:'The food catalog is empty. An administrator must add foods before automatic nutrition lookup is available.';
        },0);
      });
    }catch(error){
      if(status)status.textContent='Food catalog could not be loaded. You can still enter nutrition values manually.';
      console.warn('FitWell food catalog suggestions are unavailable:',error.message);
    }
  })();
  document.querySelectorAll('[data-water-amount]').forEach(button=>button.addEventListener('click',()=>{const input=$('amount_ml');if(input){input.value=button.dataset.waterAmount;input.focus();}}));
  submitForm('waterForm','water.php','waterStatus','Water intake saved.');
  submitForm('progressForm','progress.php','progressStatus','Progress record saved.');

  $('generateInsightsBtn').addEventListener('click', async () => {
    const button = $('generateInsightsBtn');
    if (!$('aiConsent').checked) {
      setStatus('aiGenerateStatus', 'Please confirm the data-sharing notice before generating insights.', true);
      return;
    }
    button.disabled = true;
    const oldText = button.textContent;
    button.textContent = 'Building your AI program…';
    setStatus('aiGenerateStatus', 'The AI Core is analyzing your profile and recent records to prepare a coordinated workout, nutrition, and hydration program.');
    try {
      const result = await request(`${API}generate_insights.php`, {
        method: 'POST',
        body: new URLSearchParams(),
        headers: { 'X-CSRF-Token': state.csrf }
      });
      setStatus('aiGenerateStatus', result.message || 'AI insights saved.');
      toast(result.message || 'AI insights saved.');
      await loadData();
      selectSection('insights');
      $('aiConsent').checked = false;
    } catch (error) {
      setStatus('aiGenerateStatus', error.message || 'Could not generate AI insights.', true);
    } finally {
      button.disabled = false;
      button.textContent = oldText;
    }
  });

  $('generateInsightSummaryBtn')?.addEventListener('click', async () => {
    const button = $('generateInsightSummaryBtn');
    if (!$('aiInsightSummaryConsent')?.checked) {
      setStatus('aiInsightSummaryStatus', 'Please confirm the insight-summary data-sharing notice before continuing.', true);
      return;
    }
    const oldText = button.textContent;
    button.disabled = true;
    button.textContent = 'Reviewing your records…';
    setStatus('aiInsightSummaryStatus', 'FitWell AI is turning your recorded fitness information into a plain-language summary and practical next steps.');
    try {
      const result = await request(`${API}generate_insight_summary.php`, {
        method: 'POST',
        body: new URLSearchParams({ consent: '1' }),
        headers: { 'X-CSRF-Token': state.csrf }
      });
      renderInsightSummaryResult(result.summary);
      setStatus('aiInsightSummaryStatus', result.message || 'Your AI insight summary has been saved.');
      toast(result.message || 'Your AI insight summary has been saved.');
      $('aiInsightSummaryConsent').checked = false;
      await loadData();
    } catch (error) {
      setStatus('aiInsightSummaryStatus', error.message || 'Could not generate your AI insight summary.', true);
    } finally {
      button.disabled = false;
      button.textContent = oldText;
    }
  });

  $('analyzeProgressBtn')?.addEventListener('click', async () => {
    const button = $('analyzeProgressBtn');
    if (!$('progressAnalyzerConsent')?.checked) {
      setStatus('progressAnalyzerStatus', 'Please confirm the data-sharing notice before analyzing your progress.', true);
      return;
    }
    const oldText = button.textContent;
    button.disabled = true;
    button.textContent = 'Analyzing your records…';
    setStatus('progressAnalyzerStatus', 'FitWell AI is reviewing your available measurements, training activity, exercise performance, nutrition logs, and check-ins.');
    try {
      const result = await request(`${API}analyze_progress.php`, {
        method: 'POST',
        body: new URLSearchParams({ consent: '1' }),
        headers: { 'X-CSRF-Token': state.csrf }
      });
      renderProgressAnalyzerReadiness(result.readiness || {});
      renderProgressAnalysis({ title: 'AI Progress Analysis', content: result.content, createdAt: result.createdAt });
      $('progressAnalyzerConsent').checked = false;
      setStatus('progressAnalyzerStatus', result.message || 'Your progress analysis is ready.');
      toast(result.message || 'Your progress analysis is ready.');
      await loadData();
    } catch (error) {
      setStatus('progressAnalyzerStatus', error.message || 'Could not analyze your progress.', true);
    } finally {
      button.disabled = false;
      button.textContent = oldText;
      await loadProgressAnalysis();
    }
  });


  $('detectPlateauBtn')?.addEventListener('click', async () => {
    const button = $('detectPlateauBtn');
    if (!$('plateauDetectionConsent')?.checked) {
      setStatus('plateauDetectionStatus', 'Please confirm the data-sharing notice before requesting a plateau review.', true);
      return;
    }
    const oldText = button.textContent;
    button.disabled = true;
    button.textContent = 'Reviewing records…';
    setStatus('plateauDetectionStatus', 'FitWell is checking repeated, comparable measurements and completed exercise results.');
    try {
      const result = await request(`${API}detect_plateau.php`, {
        method: 'POST',
        body: new URLSearchParams({ consent: '1' }),
        headers: { 'X-CSRF-Token': state.csrf }
      });
      renderPlateauReadiness(result.assessment || {});
      renderPlateauResult(result.assessed ? { title: 'AI Plateau Detection', content: result.content, createdAt: result.createdAt } : null, result.assessment || {});
      $('plateauDetectionConsent').checked = false;
      setStatus('plateauDetectionStatus', result.message || 'Plateau review completed.');
      toast(result.message || 'Plateau review completed.');
    } catch (error) {
      setStatus('plateauDetectionStatus', error.message || 'Could not complete plateau review.', true);
    } finally {
      button.disabled = false;
      button.textContent = oldText;
      await loadPlateauDetection();
    }
  });

  $('generatePredictionsBtn')?.addEventListener('click', async () => {
    const button = $('generatePredictionsBtn');
    if (!$('predictiveAnalyticsConsent')?.checked) {
      setStatus('predictiveAnalyticsStatus', 'Please confirm the data-sharing notice before generating predictive insights.', true);
      return;
    }
    const oldText = button.textContent;
    button.disabled = true;
    button.textContent = 'Preparing predictions…';
    setStatus('predictiveAnalyticsStatus', 'FitWell is calculating dated trends and asking the AI to explain only the supported estimates.');
    try {
      const result = await request(`${API}predict_progress.php`, {
        method: 'POST',
        body: new URLSearchParams({ consent: '1' }),
        headers: { 'X-CSRF-Token': state.csrf }
      });
      renderPredictionReadiness(result.forecast || {});
      renderPredictiveAnalytics(result.forecast || {}, result.assessed ? { title: 'AI Predictive Analytics', content: result.content, createdAt: result.createdAt } : null);
      $('predictiveAnalyticsConsent').checked = false;
      setStatus('predictiveAnalyticsStatus', result.message || 'Predictive analysis completed.');
      toast(result.message || 'Predictive analysis completed.');
    } catch (error) {
      setStatus('predictiveAnalyticsStatus', error.message || 'Could not generate predictive insights.', true);
    } finally {
      button.disabled = false;
      button.textContent = oldText;
      await loadPredictiveAnalytics();
    }
  });

  async function loadAdaptationHistory() {
    const root = $('aiAdaptationHistory');
    if (!root) return;
    try {
      const result = await request(`${API}adapt_program.php`);
      const runs = Array.isArray(result.runs) ? result.runs : [];
      if (!runs.length) {
        root.innerHTML = '<div class="empty-state panel">No adaptive reviews yet. Record some activity, then request a progress review.</div>';
        return;
      }
      root.innerHTML = runs.map(run => {
        const decision = String(run.decision || 'maintain');
        const decisionLabel = decision === 'adjust' ? 'Updates proposed' : (decision === 'insufficient_data' ? 'More data needed' : 'Program maintained');
        const decisionClass = decision === 'adjust' ? 'adjust' : (decision === 'insufficient_data' ? 'limited' : 'maintain');
        const items = Array.isArray(run.items) ? run.items : [];
        const itemHtml = items.length ? `<div class="ai-adapt-items">${items.map(item => {
          const type = String(item.insight_type || '').replaceAll('_', ' ');
          const rawStatus = String(item.review_status || '');
          const status = rawStatus === 'not_required' ? 'published' : rawStatus.replaceAll('_', ' ');
          return `<div class="ai-adapt-item"><span>${esc(type)}: ${esc(item.title || '')}</span><small>${esc(status)}</small></div>`;
        }).join('')}</div>` : '';
        return `<article class="panel ai-adapt-run-card">
          <div class="ai-adapt-run-head"><span class="ai-adapt-decision ${decisionClass}">${esc(decisionLabel)}</span><time>${dateTimeLabel(run.created_at)}</time></div>
          <p>${esc(run.summary || '')}</p>${itemHtml}
        </article>`;
      }).join('');
    } catch (error) {
      root.innerHTML = `<div class="empty-state panel">${esc(error.message || 'Could not load adaptive review history.')}</div>`;
    }
  }

  $('adaptProgramBtn').addEventListener('click', async () => {
    const button = $('adaptProgramBtn');
    if (!$('aiConsent').checked) {
      setStatus('aiAdaptStatus', 'Please confirm the data-sharing notice above before requesting an adaptive review.', true);
      return;
    }
    button.disabled = true;
    const oldText = button.textContent;
    button.textContent = 'Reviewing your progress…';
    setStatus('aiAdaptStatus', 'FitWell AI is comparing your recent records with your current published program. Any evidence-supported update will be published to you immediately; your coach can optionally edit it afterward.');
    try {
      const result = await request(`${API}adapt_program.php`, {
        method: 'POST',
        body: new URLSearchParams({ consent: '1' }),
        headers: { 'X-CSRF-Token': state.csrf }
      });
      setStatus('aiAdaptStatus', result.message || 'Adaptive review completed.');
      toast(result.message || 'Adaptive review completed.');
      $('aiConsent').checked = false;
      await loadData();
      await loadAdaptationHistory();
      selectSection('insights');
    } catch (error) {
      setStatus('aiAdaptStatus', error.message || 'Could not complete the adaptive review.', true);
    } finally {
      button.disabled = false;
      button.textContent = oldText;
    }
  });

  $('loadNutritionHistory')?.addEventListener('click', loadNutritionHistory);
  $('refreshCoachFeedback')?.addEventListener('click', loadCoachFeedback);
  const nutritionHistoryTo=$('nutritionHistoryTo'), nutritionHistoryFrom=$('nutritionHistoryFrom');
  if(nutritionHistoryTo)nutritionHistoryTo.value=new Date().toISOString().slice(0,10);
  if(nutritionHistoryFrom){const d=new Date();d.setDate(d.getDate()-29);nutritionHistoryFrom.value=d.toISOString().slice(0,10);}
    $('refreshTrainingPlans').addEventListener('click', loadTrainingPlans);
  $('refreshPlanProgress').addEventListener('click', loadPlanProgress);
  $('planProgressCompletedOn').value = new Date().toISOString().slice(0, 10);
  submitPlanProgressForm();
  $('signOutBtn').addEventListener('click',async()=>{if(!confirm('Sign out of FitWell?'))return;try{await request('../api/auth/logout.php',{method:'POST',body:new URLSearchParams(),headers:{'X-CSRF-Token':state.csrf}});}catch(e){/* logout endpoint may not require CSRF; redirect clears user flow either way */}window.location.href='../';});
  $('workout_date').value=new Date().toISOString().slice(0,10);$('recorded_on').value=new Date().toISOString().slice(0,10);
  loadData();
  loadNutritionHistory();
  loadDailyCheckin();
})();
