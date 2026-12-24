async function downloadAssessmentReport(path, filename, button) {
  button.disabled = true;
  try {
    const response = await fetch('/api/v1' + path, {
      headers: { Authorization: 'Bearer ' + token, 'X-Tenant-Slug': tenant },
    });
    if (!response.ok) {
      throw new FormRequestError(await response.json().catch(() => ({})), 'The report could not be downloaded.');
    }
    const url = URL.createObjectURL(await response.blob());
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch (failure) {
    notify(failure.message);
  } finally {
    button.disabled = false;
  }
}

const mountCourseQuizzes = (() => {
  const dialog = document.querySelector('#quiz-dialog');
  const form = document.querySelector('#quiz-form');
  const fields = document.querySelector('#quiz-fields');
  const title = document.querySelector('#quiz-dialog-title');
  const sessionStatus = document.querySelector('#quiz-session-status');
  const error = form.querySelector('.form-error');
  const submit = form.querySelector('[type="submit"]');
  const saveProgress = document.querySelector('#quiz-save-progress');
  const close = form.querySelector('.close');
  let timer;

  const quizPath = id => '/learning/quizzes/' + id;
  const attemptPath = id => '/learning/quiz-attempts/' + id;
  const nowInput = offset => new Date(Date.now() + offset).toISOString().slice(0, 16);
  const sqlTime = time => time.replace('T', ' ') + ':00';
  const asTime = value => Date.parse(value.replace(' ', 'T') + 'Z');
  const lines = value => value.split(/\r?\n/).map(line => line.trim()).filter(Boolean);

  function node(tag, content) {
    const element = document.createElement(tag);
    if (content !== undefined) element.textContent = content;
    return element;
  }

  function button(label, action) {
    const element = node('button', label);
    element.type = 'button';
    element.className = 'text-button';
    element.onclick = action;
    return element;
  }

  function input(name, label, { type = 'text', value = '', options, min, max, step, length, required = true } = {}) {
    const wrapper = node('label', label);
    wrapper.className = 'form-field';
    const control = node(options ? 'select' : type === 'textarea' ? 'textarea' : 'input');
    control.name = name;
    control.setAttribute('aria-label', label);
    control.required = required;
    if (options) options.forEach(([key, item]) => control.add(new Option(item, key)));
    else if (type !== 'textarea') control.type = type;
    if (min !== undefined) control.min = min;
    if (max !== undefined) control.max = max;
    if (step !== undefined) control.step = step;
    if (length !== undefined) control.maxLength = length;
    control.value = value;
    wrapper.append(control);
    return wrapper;
  }

  function open(heading, controls, label) {
    clearInterval(timer);
    clearFormErrors(form);
    title.textContent = heading;
    fields.replaceChildren(...controls);
    sessionStatus.hidden = true;
    error.hidden = true;
    submit.textContent = label;
    submit.hidden = !label;
    saveProgress.hidden = true;
    if (!dialog.open) dialog.showModal();
  }

  function write(path, data = {}, method = 'POST') {
    return api(path, { method, body: JSON.stringify(data) });
  }

  function onSubmit(task) {
    form.onsubmit = async event => {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      saveProgress.disabled = true;
      clearFormErrors(form);
      error.hidden = true;
      try {
        await task();
      } catch (failure) {
        showFormErrors(form, error, failure);
      } finally {
        submit.disabled = false;
        saveProgress.disabled = false;
      }
    };
  }

  function authorQuiz(path, refresh, draft = null, schoolExam = false, targets = null) {
    const questions = node('div');
    questions.className = 'learning-fields';
    let sequence = 0;
    const add = button('Add question', () => addQuestion());
    function addQuestion(existing = {}) {
      const key = ++sequence;
      const question = node('fieldset');
      const type = input('type_' + key, 'Question type', { value: existing.type || 'multiple_choice',
        options: [['multiple_choice', 'Multiple choice'], ['true_false', 'True or false'], ['short_answer', 'Short answer']] });
      const options = input('choices_' + key, 'Options, one per line', { type: 'textarea', value: existing.options?.join('\n') || '' });
      const correct = input('index_' + key, 'Correct option number', { type: 'number', value: (existing.correct_option ?? 0) + 1, min: 1, max: 6 });
      const bool = input('bool_' + key, 'Correct statement', { value: String(existing.correct_option ?? 0), options: [['0', 'True'], ['1', 'False']] });
      const accepted = input('accepted_' + key, 'Accepted answers, one per line', { type: 'textarea', value: existing.accepted_answers?.join('\n') || '' });
      function updateType() {
        const selected = type.querySelector('select').value;
        for (const [field, active] of [[options, selected === 'multiple_choice'], [correct, selected === 'multiple_choice'],
          [bool, selected === 'true_false'], [accepted, selected === 'short_answer']]) {
          field.hidden = !active;
          field.lastChild.disabled = !active;
        }
      }
      type.querySelector('select').onchange = updateType;
      updateType();
      question.dataset.question = key;
      question.append(node('legend', 'Question ' + key), type,
        input('prompt_' + key, 'Prompt', { type: 'textarea', length: 2000, value: existing.prompt || '' }),
        input('difficulty_' + key, 'Difficulty', { value: existing.difficulty || 'medium', options: [['easy', 'Easy'], ['medium', 'Medium'], ['hard', 'Hard']] }),
        input('marks_' + key, 'Points', { type: 'number', value: existing.marks || '1', min: '0.01', max: '999.99', step: '0.01' }),
        options, correct, bool, accepted);
      if (key > 1) question.append(button('Remove question', () => {
        question.remove();
        add.disabled = false;
        add.focus();
      }));
      questions.append(question);
      add.disabled = questions.children.length >= 50;
    }
    if (draft) draft.questions.forEach(addQuestion);
    else addQuestion();
    const draftTime = name => draft[name].replace(' ', 'T').slice(0, 16);
    const label = schoolExam ? 'exam' : 'quiz';
    const placement = [];
    if (targets) {
      const section = input('section_id', 'Section', { options: [['', 'Choose a section…'], ...targets.sections] });
      const subject = input('subject_id', 'Subject', { options: [['', 'Choose a subject…'], ...targets.subjects] });
      const sectionSelect = section.querySelector('select');
      const subjectSelect = subject.querySelector('select');
      const filterSubjects = () => {
        const permitted = targets.pairs ? targets.pairs.filter(pair => String(pair.section_id) === sectionSelect.value) : null;
        const available = permitted ? targets.subjects.filter(([id]) => permitted.some(item => String(item.subject_id) === String(id))) : targets.subjects;
        subjectSelect.replaceChildren(new Option('Choose a subject…', ''), ...available.map(([id, title]) => new Option(title, id)));
        subjectSelect.disabled = !sectionSelect.value;
      };
      sectionSelect.onchange = filterSubjects;
      filterSubjects();
      placement.push(section, subject);
    }
    open(draft ? 'Edit ' + label + ' draft' : 'Create ' + label, [
      input('title', schoolExam ? 'Exam title' : 'Quiz title', { length: 180, value: draft?.title || '' }),
      ...placement,
      input('starts_at', 'Opens (UTC)', { type: 'datetime-local', value: draft ? draftTime('starts_at') : nowInput(0) }),
      input('ends_at', 'Closes (UTC)', { type: 'datetime-local', value: draft ? draftTime('ends_at') : nowInput(86400000) }),
      input('duration_minutes', 'Duration in minutes', { type: 'number', value: draft?.duration_minutes ?? '30', min: 1, max: 240 }),
      input('attempt_limit', 'Attempts per student', { type: 'number', value: draft?.attempt_limit ?? '1', min: 1, max: 10 }),
      input('negative_marking', 'Points deducted for an incorrect answer', { type: 'number', value: draft?.negative_marking ?? '0', min: 0, max: '999.99', step: '0.01' }),
      input('shuffle_questions', 'Question order', { value: Number(draft?.shuffle_questions) ? 'yes' : 'no', options: [['no', 'Keep author order'], ['yes', 'Shuffle for each attempt']] }),
      questions, add,
    ], 'Save ' + label);
    onSubmit(async () => {
      const data = Object.fromEntries(new FormData(form));
      await write(path, {
        title: data.title, starts_at: sqlTime(data.starts_at), ends_at: sqlTime(data.ends_at),
        ...(targets ? { section_id: data.section_id, subject_id: data.subject_id } : {}),
        duration_minutes: data.duration_minutes, attempt_limit: data.attempt_limit, negative_marking: data.negative_marking,
        shuffle_questions: data.shuffle_questions === 'yes',
        questions: [...questions.children].map(question => {
          const key = question.dataset.question;
          const type = data['type_' + key];
          const base = { type, prompt: data['prompt_' + key], marks: data['marks_' + key], difficulty: data['difficulty_' + key] };
          if (type === 'short_answer') return { ...base, accepted_answers: lines(data['accepted_' + key]) };
          return { ...base, options: lines(data['choices_' + key] || ''),
            correct_option: type === 'true_false' ? Number(data['bool_' + key]) : Number(data['index_' + key]) - 1 };
        }),
      }, draft ? 'PUT' : 'POST');
      dialog.close();
      notify(schoolExam ? 'Exam draft saved' : 'Quiz draft saved');
      await refresh();
    });
  }

  async function showResults(quiz, page = 1) {
    try {
      const { data, meta } = await api(quizPath(quiz.id) + '/results?page=' + page);
      const rows = data.map(attempt => node('p', [
        attempt.display_name, attempt.student_number, attempt.status,
        attempt.score == null ? 'No score yet' : 'Score ' + attempt.score + ' / ' + meta.possible_points,
      ].join(' · ')));
      const reportActions = node('div');
      reportActions.className = 'learning-actions';
      const prefix = quiz.section_name ? 'exam' : 'quiz';
      reportActions.append(button('Export results CSV', event => downloadAssessmentReport(
        quizPath(quiz.id) + '/results/export', prefix + '-' + quiz.id + '-results.csv', event.currentTarget,
      )));
      if (quiz.status === 'published') reportActions.append(button('Finalize expired attempts', async event => {
        const control = event.currentTarget;
        control.disabled = true;
        try {
          const result = await write(quizPath(quiz.id) + '/finalize-expired');
          notify(result.finalized + ' expired attempts finalized.' + (result.has_more ? ' More remain. Run again.' : ''));
          await showResults(quiz, page);
        } catch (failure) {
          notify(failure.message);
        } finally {
          control.disabled = false;
        }
      }));
      if (page > 1) rows.push(button('Previous page', () => showResults(quiz, page - 1)));
      if (page * meta.per_page < meta.total) rows.push(button('Next page', () => showResults(quiz, page + 1)));
      open(quiz.title + ' results', [reportActions, ...(rows.length ? rows : [node('p', 'No attempts yet.')])], '');
    } catch (failure) {
      notify(failure.message);
    }
  }

  function endAttempt(quiz, result, refresh) {
    open(quiz.title, [
      node('p', result.status === 'expired' ? 'Time expired. Saved answers were scored.' : 'Attempt submitted.'),
      node('strong', 'Score: ' + result.score),
    ], '');
    refresh();
  }

  async function attemptQuiz(quiz, refresh, label = 'quiz') {
    try {
      const attempt = await write(quizPath(quiz.id) + '/attempts');
      if (attempt.status !== 'in_progress') { endAttempt(quiz, attempt, refresh); return; }
      open(quiz.title, attempt.questions.map((question, index) => {
        const group = node('fieldset');
        group.append(node('legend', (index + 1) + '. ' + question.prompt + ' (' + question.marks + ' points)'));
        if (question.type === 'short_answer') {
          group.append(input('question_' + question.id, 'Short answer ' + (index + 1), { value: question.answer || '', length: 2000, required: false }));
        } else {
          const options = node('div');
          options.className = 'quiz-options';
          question.options.forEach((option, optionIndex) => {
            const label = node('label');
            const choice = node('input');
            choice.type = 'radio';
            choice.name = 'question_' + question.id;
            choice.value = String(optionIndex);
            choice.checked = question.answer === choice.value;
            label.append(choice, document.createTextNode(option));
            options.append(label);
          });
          options.append(button('Clear answer', () => {
            options.querySelectorAll('input[type="radio"]').forEach(choice => { choice.checked = false; });
          }));
          group.append(options);
        }
        return group;
      }), 'Submit ' + label);
      const path = attemptPath(attempt.id);
      let answerRevision = Number.isInteger(attempt.revision) ? attempt.revision : null;
      const persist = async () => { const saved = await write(path + '/answers', {
        ...(answerRevision !== null ? { expected_revision: answerRevision } : {}),
        answers: [...new FormData(form).entries()].filter(([, value]) => value.trim())
          .map(([name, value]) => ({ question_id: Number(name.slice(9)), value })),
      }, 'PUT'); if (saved.saved && Number.isInteger(saved.revision)) answerRevision = saved.revision; return saved; };
      onSubmit(async () => {
        const saved = await persist();
        endAttempt(quiz, saved.status === 'in_progress' ? await write(path + '/submit', answerRevision !== null ? { expected_revision: answerRevision } : {}) : saved, refresh);
      });
      saveProgress.hidden = false;
      saveProgress.onclick = async () => {
        if (saveProgress.disabled) return;
        saveProgress.disabled = true;
        submit.disabled = true;
        error.hidden = true;
        try {
          const saved = await persist();
          if (saved.status !== 'in_progress') endAttempt(quiz, saved, refresh);
          else notify('Answers saved');
        } catch (failure) {
          showFormErrors(form, error, failure);
        } finally {
          saveProgress.disabled = false;
          submit.disabled = false;
        }
      };
      sessionStatus.hidden = false;
      const expires = Date.parse(attempt.expires_at);
      const updateTimer = () => {
        const seconds = Math.max(0, Math.ceil((expires - Date.now()) / 1000));
        sessionStatus.textContent = seconds ? 'Time remaining: ' + Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0')
          : 'Time is up. Your saved answers will be scored.';
      };
      sessionStatus.setAttribute('aria-live', 'off');
      updateTimer();
      timer = setInterval(updateTimer, 1000);
    } catch (failure) {
      notify(failure.message);
    }
  }

  close.onclick = () => { if (!submit.disabled) dialog.close(); };
  dialog.addEventListener('cancel', event => { if (submit.disabled) event.preventDefault(); });
  dialog.addEventListener('close', () => clearInterval(timer));

  return async (coursePath, section, author, config = {}) => {
    const path = config.school ? coursePath : coursePath + '/quizzes';
    const label = config.school ? 'exam' : 'quiz';
    let page = 1;
    let selectedExam;
    let request = 0;
    async function refresh() {
      const version = ++request;
      section.replaceChildren(...(config.school ? [] : [node('h3', 'Quizzes')]));
      if (selectedExam) section.append(button('View all exams', () => { selectedExam = undefined; page = 1; refresh(); }));
      if (author) section.append(button('Create ' + label, async event => {
        const control = event.currentTarget;
        control.disabled = true;
        try {
          const targets = config.school ? await config.targets() : null;
          if (targets && (!targets.sections.length || !targets.subjects.length)) {
            notify('A section and subject assignment is needed to create an exam.');
            return;
          }
          authorQuiz(path, async () => { page = 1; await refresh(); }, null, config.school, targets);
        } catch (failure) {
          notify(failure.message);
        } finally {
          control.disabled = false;
        }
      }));
      try {
        const params = new URLSearchParams({ page });
        if (selectedExam) params.set('exam_id', selectedExam);
        const { data, meta } = await api(config.school ? path + '?' + params : path);
        if (version !== request) return;
        if (!data.length) section.append(node('p', config.school ? 'No exams available.' : 'No quizzes available.'));
        for (const quiz of data) {
          const item = node('article');
          item.className = 'learning-lesson';
          item.id = (config.school ? 'school-exam-' : 'course-quiz-') + quiz.id;
          item.append(node('strong', quiz.title), node('p',
            quiz.duration_minutes + ' minutes · ' + quiz.attempt_limit + ' attempt limit · Closes ' + quiz.ends_at + ' UTC'));
          if (config.school) item.append(node('p', [quiz.class_name, quiz.section_name, quiz.subject_name].join(' · ')));
          if (author) {
            if (quiz.status === 'draft') {
              item.append(button('Edit ' + label + ' draft', async () => {
                try {
                  const { data } = await api(quizPath(quiz.id));
                  authorQuiz(quizPath(quiz.id), refresh, data, config.school);
                } catch (failure) { notify(failure.message); }
              }), button('Publish ' + label, async () => {
                try { await write(quizPath(quiz.id) + '/publish'); await refresh(); }
                catch (failure) { notify(failure.message); }
              }));
            }
            item.append(button(config.school ? 'Exam results' : 'Quiz results', () => showResults(quiz)));
          } else {
            const latest = quiz.attempts[0];
            if (latest?.score != null) item.append(node('p', 'Latest score: ' + latest.score + ' / ' + quiz.possible_points));
            const scored = quiz.attempts.filter(attempt => attempt.score != null);
            if (scored.length > 1) {
              const best = scored.reduce((first, second) => Number(first.score) >= Number(second.score) ? first : second);
              item.append(node('p', 'Best score: ' + best.score + ' / ' + quiz.possible_points));
            }
            const resumed = latest?.status === 'in_progress';
            if (resumed || (quiz.attempts.length < quiz.attempt_limit && Date.now() >= asTime(quiz.starts_at) && Date.now() < asTime(quiz.ends_at))) {
              const start = button((resumed ? 'Resume ' : 'Start ') + label, async () => {
                start.disabled = true;
                try { await attemptQuiz(quiz, refresh, label); } finally { start.disabled = false; }
              });
              item.append(start);
            } else if (Date.now() < asTime(quiz.starts_at)) {
              item.append(node('p', 'Opens ' + quiz.starts_at + ' UTC'));
            }
          }
          section.append(item);
        }
        if (meta && page > 1) section.append(button('Previous exams', () => { page--; refresh(); }));
        if (meta && page * meta.per_page < meta.total) section.append(button('Next exams', () => { page++; refresh(); }));
      } catch (failure) {
        if (version === request) section.append(node('p', failure.message));
      }
    }
    await refresh();
    return async examId => {
      const target = String(examId);
      selectedExam = target;
      page = 1;
      await refresh();
      if (selectedExam !== target) return;
      const item = document.getElementById('school-exam-' + target);
      if (!item) throw new Error('This exam is no longer available.');
      focusHomeDestination(item);
    };
  };
})();
