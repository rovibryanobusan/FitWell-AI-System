/* FitWell exercise-by-exercise demo cards.
 * Exercise names are looked up against FitWell's local exercises.json catalog.
 * No profile data, logs, recommendation text, or external catalog requests are sent.
 */
(function () {
  'use strict';

  const endpoint = '../api/exercise_library.php?q=';
  const cache = new Map();
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[ch]);

  function parseWorkoutExercises(content) {
    const lines = String(content || '').split(/\r?\n/);
    const found = [];
    let session = 'Workout session';
    const sessionPattern = /^(?:DAY\s+\d+|SESSION\s+\d+|MONDAY|TUESDAY|WEDNESDAY|THURSDAY|FRIDAY|SATURDAY|SUNDAY)\b/i;
    const exercisePattern = /^\s*[•*\-]\s*(.+?)\s+[—–-]\s*(\d+)\s+sets?\s*[×x]\s*(.+?)(?:\s*;\s*rest\s*(\d+)\s*sec(?:onds?)?)?(?:\.\s*(.*))?\s*$/i;

    lines.forEach((line) => {
      const clean = line.trim();
      if (!clean) return;
      if (sessionPattern.test(clean)) {
        session = clean.replace(/[—–-].*$/, '').trim();
        return;
      }
      const match = clean.match(exercisePattern);
      if (!match) return;
      const name = match[1].trim().replace(/[.:;]+$/, '');
      if (!name || name.length > 100) return;
      found.push({
        name,
        sets: match[2],
        reps: match[3].trim().replace(/[.;]+$/, ''),
        rest: match[4] || '',
        cues: (match[5] || '').trim(),
        session
      });
    });
    return found.slice(0, 20);
  }

  function exerciseCardMarkup(item, index, keyPrefix, options) {
    const settings = options || {};
    const name = escapeHtml(item.name);
    const prescription = [
      item.sets ? `${item.sets} sets` : '',
      item.reps || '',
      item.rest ? `${item.rest} sec rest` : ''
    ].filter(Boolean).join(' · ');
    const heading = settings.hideHeading ? '' : `<div class="fw-exercise-demo-head">
        <div><span class="fw-exercise-kicker">EXERCISE ${index + 1}${item.session ? ` · ${escapeHtml(item.session)}` : ''}</span><h4>${name}</h4></div>
        ${prescription ? `<span class="fw-exercise-prescription">${escapeHtml(prescription)}</span>` : ''}
      </div>`;
    return `<article class="fw-exercise-demo" data-fw-exercise-demo data-fw-exercise-name="${name}" data-fw-card-key="${escapeHtml(keyPrefix || 'exercise')}-${index}">
      ${heading}
      <div class="fw-exercise-demo-layout">
        <div class="fw-exercise-demo-media" data-fw-demo-media><div class="fw-demo-loading"><span class="fw-demo-spinner"></span><span>Loading the matching exercise demonstration…</span></div></div>
        <div class="fw-exercise-demo-information">
          <section class="fw-demo-section"><h5>Movement steps</h5><ol data-fw-demo-steps><li>Loading the exercise sequence…</li></ol></section>
          <div class="fw-demo-two-col">
            <section class="fw-demo-section fw-demo-good"><h5>Posture checkpoints</h5><ul data-fw-demo-cues><li>Keep the movement controlled and within a comfortable range.</li></ul></section>
            <section class="fw-demo-section fw-demo-caution"><h5>Common mistakes</h5><ul data-fw-demo-mistakes><li>Do not rush or force the movement.</li></ul></section>
          </div>
          <p class="fw-demo-breathing" data-fw-demo-breathing>Breathing: Keep breathing steadily; avoid holding your breath.</p>
          ${item.cues ? `<p class="fw-demo-ai-tip"><strong>FitWell AI coaching cue:</strong> ${escapeHtml(item.cues)}</p>` : ''}
        </div>
      </div>
      <p class="fw-demo-source">Demonstration and exercise reference: <a href="https://github.com/luisaraujoc/free-exercise-db-api" target="_blank" rel="noopener noreferrer">Free Exercise DB with Videos</a>.</p>
    </article>`;
  }

  function renderRecommendationGuides(content, keyPrefix) {
    const exercises = parseWorkoutExercises(content);
    if (!exercises.length) return '';
    return `<section class="fw-exercise-demo-section" aria-label="Exercise demonstrations">
      <div class="fw-exercise-demo-section-heading"><div><span class="fw-exercise-kicker">WATCH · LEARN · MOVE</span><h4>Exercise-by-exercise demonstrations</h4><p>Open each clip, follow the movement steps, and check your posture before starting. Stop if a movement causes pain, dizziness, or unusual symptoms.</p></div><span class="fw-exercise-count">${exercises.length} exercise${exercises.length === 1 ? '' : 's'}</span></div>
      <div class="fw-exercise-demo-list">${exercises.map((item, index) => exerciseCardMarkup(item, index, keyPrefix)).join('')}</div>
    </section>`;
  }

  function renderSingleExercise(name, prescription, keyPrefix) {
    return exerciseCardMarkup({ name, ...(prescription || {}), session: '' }, 0, keyPrefix || 'plan', { hideHeading: true });
  }

  async function fetchGuide(name) {
    const key = name.trim().toLowerCase();
    if (cache.has(key)) return cache.get(key);
    const promise = fetch(`${endpoint}${encodeURIComponent(name)}`, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
      cache: 'default'
    }).then(async (response) => {
      const result = await response.json().catch(() => ({}));
      if (!response.ok || !result.ok || !result.exercise) {
        throw new Error(result.message || 'A matching exercise demo is not available.');
      }
      return result.exercise;
    });
    cache.set(key, promise);
    try {
      return await promise;
    } catch (error) {
      cache.delete(key);
      throw error;
    }
  }

  function listMarkup(items, emptyText) {
    const list = Array.isArray(items) ? items.filter((value) => typeof value === 'string' && value.trim()) : [];
    if (!list.length) return `<li>${escapeHtml(emptyText)}</li>`;
    return list.map((text) => `<li>${escapeHtml(text)}</li>`).join('');
  }

  function renderMedia(card, guide) {
    const mediaRoot = card.querySelector('[data-fw-demo-media]');
    const videos = guide.videos || {};
    const posters = guide.thumbnails || {};
    const available = ['male', 'female'].filter((model) => videos[model]);
    const active = available.includes('male') ? 'male' : (available[0] || '');
    if (!active) {
      if (posters.male || posters.female) {
        const poster = posters.male || posters.female;
        mediaRoot.innerHTML = `<img class="fw-demo-poster-only" src="${escapeHtml(poster)}" alt="${escapeHtml(guide.name)} demonstration preview" loading="lazy"><p class="fw-demo-no-video">A playable clip is not available for this movement.</p>`;
      } else {
        mediaRoot.innerHTML = `<div class="fw-demo-unavailable"><span aria-hidden="true">▶</span><strong>Video demo unavailable</strong><p>No matching video was returned for “${escapeHtml(guide.name)}”. Follow the movement steps and ask your coach if you need clarification.</p></div>`;
      }
      return;
    }
    const modelButtons = available.length > 1
      ? `<div class="fw-demo-model-toggle" role="group" aria-label="Choose demonstration model">${available.map((model) => `<button type="button" data-fw-demo-model="${model}" class="${model === active ? 'active' : ''}">${model === 'male' ? 'Male demo' : 'Female demo'}</button>`).join('')}</div>`
      : '';
    const poster = posters[active] || posters[available.find((model) => posters[model])] || '';
    mediaRoot.innerHTML = `${modelButtons}<video class="fw-demo-video" controls playsinline preload="metadata"${poster ? ` poster="${escapeHtml(poster)}"` : ''} aria-label="${escapeHtml(guide.name)} exercise demonstration"><source src="${escapeHtml(videos[active])}" type="video/mp4">Your browser does not support HTML video.</video><div class="fw-demo-media-caption">${escapeHtml(guide.name)} · step-by-step movement reference</div>`;
    const video = mediaRoot.querySelector('video');
    if (video) {
      video.dataset.activeModel = active;
      video.addEventListener('error', () => {
        mediaRoot.innerHTML = `<div class="fw-demo-unavailable"><span aria-hidden="true">▶</span><strong>Demonstration video unavailable</strong><p>The video file could not be loaded. You can still follow the movement steps, posture checkpoints, and common-mistake guidance beside this panel.</p></div>`;
      }, { once: true });
    }
  }

  async function hydrateCard(card) {
    if (card.dataset.fwLoaded === '1' || card.dataset.fwLoading === '1') return;
    card.dataset.fwLoading = '1';
    const name = card.dataset.fwExerciseName || '';
    try {
      const guide = await fetchGuide(name);
      card.__fitwellExerciseGuide = guide;
      renderMedia(card, guide);
      const steps = Array.isArray(guide.steps) ? guide.steps : [];
      const cues = Array.isArray(guide.formCues) ? guide.formCues : [];
      const mistakes = Array.isArray(guide.commonMistakes) ? guide.commonMistakes : [];
      card.querySelector('[data-fw-demo-steps]').innerHTML = listMarkup(steps, 'Start in a stable position and move slowly through a comfortable range.');
      card.querySelector('[data-fw-demo-cues]').innerHTML = listMarkup(cues, 'Keep the movement controlled and maintain a comfortable, stable posture.');
      card.querySelector('[data-fw-demo-mistakes]').innerHTML = listMarkup(mistakes, 'Avoid rushing, bouncing, or forcing the range of motion.');
      const breathing = card.querySelector('[data-fw-demo-breathing]');
      breathing.textContent = guide.breathing ? `Breathing: ${guide.breathing}` : 'Breathing: Keep breathing steadily; avoid holding your breath.';
      card.classList.add('fw-demo-loaded');
      card.dataset.fwLoaded = '1';
    } catch (error) {
      const media = card.querySelector('[data-fw-demo-media]');
      media.innerHTML = `<div class="fw-demo-unavailable"><span aria-hidden="true">▶</span><strong>Specific demo not available</strong><p>${escapeHtml(error.message || 'The exercise library could not find an exact match.')}</p></div>`;
      card.querySelector('[data-fw-demo-steps]').innerHTML = '<li>Use the FitWell coaching cue shown below as a reminder, not as a substitute for a demonstration.</li>';
      card.querySelector('[data-fw-demo-cues]').innerHTML = '<li>Move slowly and stay within a comfortable range.</li><li>Stop if you feel pain, dizziness, or unusual symptoms.</li>';
      card.querySelector('[data-fw-demo-mistakes]').innerHTML = '<li>Do not copy another exercise as a substitute.</li>';
      card.querySelector('[data-fw-demo-breathing]').textContent = 'Breathing: Continue breathing naturally; do not hold your breath.';
      card.classList.add('fw-demo-unmatched');
      card.dataset.fwLoaded = '1';
    } finally {
      delete card.dataset.fwLoading;
    }
  }

  function hydrate(root) {
    if (!root || typeof root.querySelectorAll !== 'function') return;
    const cards = Array.from(root.querySelectorAll('[data-fw-exercise-demo]'));
    if (!cards.length) return;
    let cursor = 0;
    const worker = async () => {
      while (cursor < cards.length) {
        const card = cards[cursor++];
        await hydrateCard(card);
      }
    };
    // Keep the public exercise lookup service to a modest number of parallel requests.
    Promise.all([worker(), worker(), worker()]).catch(() => {});
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-fw-demo-model]');
    if (!button) return;
    const card = button.closest('[data-fw-exercise-demo]');
    const guide = card && card.__fitwellExerciseGuide;
    if (!guide) return;
    const model = button.dataset.fwDemoModel;
    const videoUrl = guide.videos && guide.videos[model];
    if (!videoUrl) return;
    const video = card.querySelector('video.fw-demo-video');
    if (!video) return;
    const poster = guide.thumbnails && guide.thumbnails[model];
    video.pause();
    video.src = videoUrl;
    if (poster) video.poster = poster;
    video.load();
    video.dataset.activeModel = model;
    video.addEventListener('error', () => {
      const mediaRoot = card.querySelector('[data-fw-demo-media]');
      if (mediaRoot) {
        mediaRoot.innerHTML = `<div class="fw-demo-unavailable"><span aria-hidden="true">▶</span><strong>Demonstration video unavailable</strong><p>This version of the demonstration could not be loaded. You can still follow the exercise guidance beside this panel.</p></div>`;
      }
    }, { once: true });
    card.querySelectorAll('[data-fw-demo-model]').forEach((item) => item.classList.toggle('active', item === button));
  });

  window.FitWellExerciseDemo = {
    parseWorkoutExercises,
    renderRecommendationGuides,
    renderSingleExercise,
    hydrate
  };
})();
