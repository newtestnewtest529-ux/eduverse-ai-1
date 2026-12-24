(() => {
  if (!token || !tenant) return;
  const panel = document.querySelector('#course-workspace');
  const picker = document.querySelector('#workspace-course');
  const status = document.querySelector('#workspace-course-status');
  const outline = document.querySelector('#workspace-outline');
  const dialog = document.querySelector('#learning-dialog');
  const form = document.querySelector('#learning-form');
  const editor = form.querySelector('.learning-fields');
  const error = form.querySelector('.form-error');
  const save = form.querySelector('[type="submit"]');
  let viewer;
  let outlineRequest = 0;
  const selectedLessons=new Map();
  let showLesson=null;
  let courseTabs=null;
  const selectedTabs=new Map();

  function field(name, label, value = '', type = 'text', options = []) {
    const element = document.createElement('label');
    element.className = 'form-field';
    element.textContent = label;
    const input = document.createElement(type === 'select' || type === 'textarea' ? type : 'input');
    input.name = name;
    input.setAttribute('aria-label', label);
    input.required = true;
    if (type === 'select') {
      input.add(new Option('Choose…', ''));
      for (const [id, title] of options) input.add(new Option(title, id));
    } else if (type !== 'textarea') {
      input.type = type;
    }
    if (name === 'title') input.maxLength = 180;
    if (name === 'display_name') { input.minLength = 2; input.maxLength = 180; }
    if (name === 'email') input.maxLength = 254;
    if (name === 'staff_number') input.maxLength = 60;
    if (name === 'job_title') { input.required = false; input.maxLength = 100; }
    if (name === 'password') { input.minLength = 12; input.maxLength = 72; input.autocomplete = 'new-password'; }
    if (name === 'content') input.maxLength = 16000;
    if (type === 'number') { input.min = 1; input.max = 65535; }
    if (name === 'max_score' || name === 'score') {
      input.min = name === 'score' ? '0' : '0.01';
      input.step = '0.01';
      input.max = 10000;
    }
    if (name === 'feedback') { input.required = false; input.maxLength = 8000; }
    if (name === 'instructions' || name === 'submission_text') input.maxLength = 16000;
    input.value = value;
    element.append(input);
    return element;
  }

  function edit(title, controls, operation, saved = render, buttonLabel = 'Save') {
    save.textContent=buttonLabel;save.hidden=false;
    document.querySelector('#learning-dialog-title').textContent = title;
    clearFormErrors(form);
    editor.replaceChildren(...controls);
    error.hidden = true;
    form.onsubmit = async event => {
      event.preventDefault();
      if (save.disabled) return;
      save.disabled = true;
      clearFormErrors(form);
      error.hidden = true;
      try {
        const payload=Object.fromEntries(new FormData(form));
        editor.inert=true;
        const result=await operation(payload);
        dialog.close();
        notify('Saved');
        document.dispatchEvent(new Event('home:refresh'));
        await saved(result);
      } catch (failure) {
        if (dialog.open) showFormErrors(form, error, failure);
        else notify(failure.message);
      } finally {
        editor.inert=false;
        save.disabled = false;
      }
    };
    dialog.showModal();
  }

  function button(label, callback) {
    const element = document.createElement('button');
    element.className = 'text-button';
    element.type = 'button';
    element.textContent = label;
    element.onclick = callback;
    return element;
  }

  const post = (path, data, method = 'POST') => api(path, { method, body: JSON.stringify(data) });
  const nextPosition = records => Math.max(0, ...records.map(item => Number(item.position))) + 1;

  async function lessonEditor(module, lesson = {}) {
    const path = lesson.id ? '/learning/lessons/' + lesson.id : '/learning/modules/' + module.id + '/lessons';
    const method = lesson.id ? 'PUT' : 'POST';
    try{
      const courseId=picker.value,first=await api('/learning/courses/'+courseId+'/assets');const assets=[...first.data];for(let page=2;page<=Math.ceil(first.meta.total/25);page++)assets.push(...(await api('/learning/courses/'+courseId+'/assets?page='+page)).data);
      if(picker.value!==courseId)return;
      const type=field('content_type','Content type',lesson.content_type||'text','select',[['text','Text'],['resource','HTTPS resource link'],['blocks','Rich content and practice'],['video','Managed video']]);
      const content=field('content','Lesson text or HTTPS URL',['text','resource',undefined].includes(lesson.content_type)?lesson.content||'':'','textarea');
      const rich=window.learningDeliveryUI.richEditor(lesson.content_type==='blocks'?lesson.content:'');
      const video=field('video_asset_id','Uploaded course video',lesson.content_type==='video'?lesson.content:'','select',assets.filter(asset=>asset.kind==='video').map(asset=>[asset.id,asset.name]));
      const change=()=>{const value=type.querySelector('select').value;content.hidden=['blocks','video'].includes(value);content.querySelector('textarea').disabled=content.hidden;rich.host.hidden=value!=='blocks';rich.host.disabled=rich.host.hidden;video.hidden=value!=='video';video.querySelector('select').disabled=video.hidden;};type.querySelector('select').onchange=change;change();
      edit(lesson.id?'Edit lesson':'Add lesson',[field('title','Lesson title',lesson.title),field('position','Position',lesson.position??nextPosition(module.lessons),'number'),type,content,rich.host,video,text('p','Upload managed videos in Course materials and managed videos first. Practice checks provide feedback without recording assessment marks.'),field('published','Visibility',lesson.published_at?'published':'draft','select',[['draft','Draft'],['published','Published']])],data=>post(path,{title:data.title,position:Number(data.position),content_type:data.content_type,content:data.content_type==='blocks'?rich.value():data.content_type==='video'?data.video_asset_id:data.content,published:data.published==='published'},method));
    }catch(error){notify(error.message);}
  }

  function renderLesson(module, lesson, author) {
    const courseId=picker.value;
    const item = document.createElement('details');
    item.id = 'course-lesson-' + lesson.id;
    item.className = 'learning-lesson';
    const summary = document.createElement('summary');
    summary.textContent = lesson.title + (author && !lesson.published_at ? ' · Draft' : '');
    item.append(summary);
    if (lesson.content_type === 'resource' && /^https:\/\//i.test(lesson.content)) {
      const link = document.createElement('a');
      link.textContent = 'Open lesson resource';
      link.href = lesson.content;
      link.target = '_blank';
      link.rel = 'noopener noreferrer';
      item.append(link);
    } else if(lesson.content_type==='blocks'){item.append(window.learningDeliveryUI.rich(lesson.content));
    } else if(lesson.content_type==='video'){item.append(window.learningDeliveryUI.video(lesson.content));
    } else {
      const body = document.createElement('p');
      body.textContent = lesson.content;
      item.append(body);
    }
    const actions = document.createElement('div');
    actions.className = 'learning-actions';
    if (author) {
      actions.append(button('Edit lesson', () => lessonEditor(module, lesson)));
    } else {
      const complete = button(lesson.completed_at ? 'Completed' : 'Mark complete', async () => {
        complete.disabled = true;
        try {
          await post('/learning/lessons/' + lesson.id + '/completion', {}, 'PUT');
          complete.textContent = 'Completed';
          selectedLessons.delete(String(courseId));
          document.dispatchEvent(new Event('home:refresh'));
          if(picker.value===courseId){await render();if(picker.value===courseId)showLesson?.(null,true);}
        } catch (failure) {
          complete.disabled = false;
          notify(failure.message);
        }
      });
      complete.disabled = Boolean(lesson.completed_at);
      actions.append(complete);
    }
    if(!author)actions.append(button('Understand with AI',()=>window.learningCompanionOpen?.({lessonId:lesson.id,title:lesson.title})));
    if(!author)actions.append(button('Ask about this lesson',()=>window.learningHelpOpen?.({lessonId:lesson.id,title:lesson.title})));
    if(!author&&lesson.completed_at)actions.append(button('Reflect on this lesson',async()=>{try{const current=await api('/learning/lessons/'+lesson.id+'/reflection');const reflection=field('reflection_text','What did you learn? What will you try next?',current.reflection_text,'textarea');reflection.querySelector('textarea').maxLength=1000;reflection.querySelector('textarea').required=false;edit('Your private lesson reflection',[reflection,text('p','Only you can read this reflection. Clear the text and save to remove its contents.')],data=>post('/learning/lessons/'+lesson.id+'/reflection',{reflection_text:data.reflection_text,revision:current.revision},'PUT'),()=>{});}catch(error){notify(error.message);}}));
    item.append(actions);
    return item;
  }

  async function enroll(coursePath) {
    try {
      const { data } = await api('/students');
      if (!data.length) { notify('Add a student before enrolling anyone.'); return; }
      edit('Enroll student in course', [field('student_id', 'Student', '', 'select',
        data.map(student => [student.id, student.display_name + ' · ' + student.student_number]))],
      payload => post(coursePath + '/enrollments', payload));
    } catch (failure) {
      notify(failure.message);
    }
  }

  function addTeacher() {
    edit('Add teacher account', [
      field('display_name', 'Teacher name'),
      field('email', 'Email address', '', 'email'),
      field('staff_number', 'Staff number'),
      field('job_title', 'Job title (optional)'),
      field('password', 'Temporary password', '', 'password'),
    ], data => post('/teachers', data));
  }

  async function assignTeacher(coursePath) {
    try {
      const { data } = await api('/teachers');
      if (!data.length) { notify('Add a teacher account first.'); return; }
      edit('Assign course instructor', [field('user_id', 'Teacher', '', 'select',
        data.map(teacher => [teacher.user_id, teacher.display_name + ' · ' + teacher.staff_number]))],
      payload => post(coursePath + '/instructor', payload, 'PUT'));
    } catch (failure) {
      notify(failure.message);
    }
  }

  const sqlDate = value => value.replace('T', ' ') + ':00';
  const toLocalInput = date => date.toISOString().slice(0, 16);
  const assignmentPath = id => '/learning/assignments/' + id;

  function addAssignment(coursePath) {
    const now = new Date();
    const due = new Date(now.getTime() + 86400000);
    edit('Add assignment', [
      field('title', 'Assignment title'),
      field('instructions', 'Instructions', '', 'textarea'),
      field('available_at', 'Opens (UTC)', toLocalInput(now), 'datetime-local'),
      field('due_at', 'Deadline (UTC)', toLocalInput(due), 'datetime-local'),
      field('max_score', 'Maximum score', 100, 'number'),
    ], data => post(coursePath + '/assignments', {
      ...data, available_at: sqlDate(data.available_at), due_at: sqlDate(data.due_at),
    }));
  }

  function text(tag, value) {
    const node = document.createElement(tag);
    node.textContent = value;
    return node;
  }

  async function renderGradebook(path, container, page = 1) {
    container.replaceChildren(text('p', 'Loading gradebook…'));
    try {
      const { data, meta } = await api(path + '/gradebook?page=' + page);
      container.replaceChildren();
      const id = path.split('/').at(-1);
      container.append(button('Export gradebook CSV', event => downloadAssessmentReport(
        path + '/gradebook/export', 'course-' + id + '-gradebook.csv', event.currentTarget,
      )));
      if (!data.length) { container.append(text('p', 'No learners are enrolled yet.')); return; }
      const table = document.createElement('table');
      table.className = 'learning-gradebook';
      const heading = table.createTHead().insertRow();
      for (const label of ['Student', 'Assignments submitted', 'Assignments graded', 'Assignment points', 'Quizzes completed', 'Best quiz points']) {
        const column = text('th', label);
        column.scope = 'col';
        heading.append(column);
      }
      const body = table.createTBody();
      for (const result of data) {
        const row = body.insertRow();
        const name = text('th', result.display_name + ' · ' + result.student_number);
        name.scope = 'row';
        row.append(name, text('td', result.submitted), text('td', result.graded),
          text('td', result.points_earned === null ? '—' : result.points_earned + ' / ' + result.graded_points_possible),
          text('td', result.quizzes_graded),
          text('td', result.quiz_points_earned === null ? '—' : result.quiz_points_earned + ' / ' + result.quiz_points_possible));
      }
      container.append(table);
      if (page > 1) container.append(button('Previous gradebook page', () => renderGradebook(path, container, page - 1)));
      if (page * meta.per_page < meta.total) container.append(button('Next gradebook page', () => renderGradebook(path, container, page + 1)));
    } catch (failure) {
      container.replaceChildren(text('p', failure.message));
    }
  }

  async function renderSubmissions(assignment, container, page = 1) {
    container.replaceChildren(text('p', 'Loading submissions…'));
    try {
      const path = assignmentPath(assignment.id) + '/submissions';
      const { data, meta } = await api(path + '?page=' + page);
      container.replaceChildren(text('p', meta.total ? meta.total + ' submissions' : 'No submissions yet.'));
      for (const submission of data) {
        const record = document.createElement('details');
        record.className = 'learning-lesson';
        record.append(text('summary', submission.display_name + ' · ' + submission.student_number));
        if (submission.graded_at) record.append(text('p', 'Score: ' + submission.score + ' / ' + assignment.max_score));
        for (const version of submission.versions) {
          record.append(text('strong', 'Version ' + version.version_number), text('p', version.submission_text));
          record.append(window.learningDeliveryUI.downloads(version.attachments||[],'Download v'+version.version_number+': '));
        }
        record.append(button(submission.graded_at ? 'Update grade' : 'Grade submission', () => edit(
          'Grade ' + submission.display_name, [
            field('score', 'Score (maximum ' + assignment.max_score + ')', submission.score ?? '', 'number'),
            field('feedback', 'Feedback', submission.feedback ?? '', 'textarea'),
          ], data => post(path + '/' + submission.id + '/grade', { ...data, version_number: submission.version_number, ...(submission.grade_revision !== undefined ? { expected_grade_revision: Number(submission.grade_revision) } : {}) }, 'PUT'),
          () => renderSubmissions(assignment, container, page),
        )));
        container.append(record);
      }
      if (page > 1) container.append(button('Previous submissions', () => renderSubmissions(assignment, container, page - 1)));
      if (page * meta.per_page < meta.total) container.append(button('Next submissions', () => renderSubmissions(assignment, container, page + 1)));
    } catch (failure) {
      container.replaceChildren(text('p', failure.message));
    }
  }

  function renderAssignments(coursePath, records, author) {
    const section = document.createElement('section');
    section.className = 'learning-module';
    section.append(text('h3', 'Assignments'));
    if (author) section.append(button('Add assignment', () => addAssignment(coursePath)));
    if (!records.length) section.append(text('p', 'No assignments available.'));
    for (const assignment of records) {
      const entry = document.createElement('details');
      entry.id = 'course-assignment-' + assignment.id;
      entry.className = 'learning-lesson';
      entry.append(text('summary', assignment.title), text('p', assignment.instructions),
        text('p', 'Deadline: ' + assignment.due_at + ' UTC · ' + assignment.max_score + ' points'));
      if (author) {
        const results = document.createElement('div');
        entry.append(button('Review submissions', () => renderSubmissions(assignment, results)), results);
      } else {
        if (assignment.submitted_at) entry.append(text('p', 'Submitted version ' + assignment.version_number), text('p', assignment.submission_text));
        entry.append(window.learningDeliveryUI.downloads(assignment.attachments||[]));
        if (assignment.graded_at) {
          entry.append(text('p', 'Score: ' + assignment.score + ' / ' + assignment.max_score));
          if (assignment.feedback) entry.append(text('p', assignment.feedback));
        } else if (Date.now() <= Date.parse(assignment.due_at.replace(' ', 'T') + 'Z')) {
          const currentCourse=picker.value;
          entry.append(button(assignment.submitted_at ? 'Submit revision' : 'Submit work',()=>window.learningDeliveryUI.answer({assignment,api,post,edit,field,text,refresh:render,isCurrent:()=>picker.value===currentCourse})));
        } else {
          entry.append(text('p', 'Submissions closed.'));
        }
        if(assignment.graded_at||Date.now()>Date.parse(assignment.due_at.replace(' ','T')+'Z')){const currentCourse=picker.value;entry.append(button('Review attachments and unused uploads',()=>window.learningDeliveryUI.answer({assignment,api,post,edit,field,text,refresh:render,isCurrent:()=>picker.value===currentCourse})));}
      }
      section.append(entry);
    }
    return section;
  }

  function learnerPlayer(course,modules,progress){
    const lessons=modules.flatMap(module=>module.lessons);
    const hero=text('section','');hero.className='learning-progress-card';hero.setAttribute('aria-label','Course progress');
    hero.append(text('p','YOUR LEARNING JOURNEY'),text('h3',course.title),text('p',course.description||'Learn at your own pace. Complete lessons as you work through the course.'));
    const meter=document.createElement('progress');meter.max=100;meter.value=progress.percent;meter.setAttribute('aria-label','Lesson completion');hero.append(meter,text('p',progress.percent+'% complete | '+progress.remaining+' lessons remaining'));
    if(!lessons.length){hero.append(text('p','No published lessons yet. Your instructor will publish course content here. Open Assessments to view assignments and quizzes.'));outline.append(hero);return;}
    const layout=document.createElement('div');layout.className='learning-player';
    const nav=document.createElement('nav');nav.className='learning-contents';nav.setAttribute('aria-label','Course lessons');nav.append(text('h3','Course contents'));
    const reader=document.createElement('section');reader.className='learning-reader';reader.setAttribute('aria-label','Lesson reader');
    const entries=new Map(),links=new Map();
    for(const module of modules){
      if(!module.lessons.length)continue;
      const done=module.lessons.filter(lesson=>lesson.completed_at).length;
      nav.append(text('h4',module.title),text('small',done+' / '+module.lessons.length+' complete'));
      for(const lesson of module.lessons){
        const link=button('Open lesson: '+lesson.title,()=>select(lesson.id,true));link.className='learning-lesson-link';
        const indicator=text('small',lesson.completed_at?'Completed':'Not completed');link.append(indicator);nav.append(link);links.set(String(lesson.id),link);
        const entry=renderLesson(module,lesson,false);entry.open=true;entry.hidden=true;reader.append(entry);entries.set(String(lesson.id),entry);
      }
    }
    const controls=document.createElement('div');controls.className='learning-actions learning-player-controls';
    const previous=button('Previous lesson',()=>step(-1)),next=button('Next lesson',()=>step(1));controls.append(previous,next);reader.append(controls);
    let active;
    function select(id,focus=false){
      const key=String(id??active);if(!entries.has(key))return;
      active=key;selectedLessons.set(String(course.id),key);
      for(const [item,entry] of entries){entry.hidden=item!==key;if(item===key)entry.open=true;}
      for(const [item,link] of links){if(item===key)link.setAttribute('aria-current','step');else link.removeAttribute('aria-current');}
      const index=lessons.findIndex(lesson=>String(lesson.id)===key);previous.disabled=index===0;next.disabled=index===lessons.length-1;
      if(focus){const summary=entries.get(key).querySelector('summary');summary.tabIndex=-1;summary.focus({preventScroll:true});summary.scrollIntoView({block:'nearest',behavior:'auto'});}
    }
    function step(delta){const index=lessons.findIndex(lesson=>String(lesson.id)===active);if(lessons[index+delta])select(lessons[index+delta].id,true);}
    const continueButton=button(progress.next_lesson_id?'Continue learning':'Review course',()=>select(progress.next_lesson_id||lessons[0].id,true));continueButton.className='primary';hero.append(continueButton);
    if(progress.total&&progress.completed===progress.total)hero.append(text('p','All published lessons completed. Review your lessons or open Assessments for assignments and quizzes.'));
    layout.append(nav,reader);outline.append(hero,layout);
    const saved=selectedLessons.get(String(course.id));select(entries.has(String(saved))?saved:progress.next_lesson_id||lessons[0].id);
    showLesson=select;
  }

  function tabsForCourse(id,author){
    const nav=document.createElement('div');nav.className='learning-workspace-tabs';nav.setAttribute('role','tablist');nav.setAttribute('aria-label','Course sections');
    const entries=[['content','Content'],...(author?[['learners','Learners']]:[]),['assessments','Assessments'],['live','Live classes'],['boards','Boards'],...(author?[['settings','Settings']]:[])];
    const panes={},buttons={},loaders={},loaded=new Set();let active;
    for(const [key,label] of entries){const pane=document.createElement('section'),tab=button(label,()=>select(key));pane.id='learning-pane-'+key;pane.className='learning-tab-panel';pane.setAttribute('role','tabpanel');pane.setAttribute('aria-labelledby','learning-tab-'+key);pane.tabIndex=0;tab.id='learning-tab-'+key;tab.setAttribute('role','tab');tab.setAttribute('aria-controls',pane.id);tab.onkeydown=event=>{const at=entries.findIndex(e=>e[0]===key);let next;if(event.key==='ArrowRight')next=(at+1)%entries.length;if(event.key==='ArrowLeft')next=(at-1+entries.length)%entries.length;if(event.key==='Home')next=0;if(event.key==='End')next=entries.length-1;if(next!==undefined){event.preventDefault();select(entries[next][0]);buttons[entries[next][0]].focus();}};nav.append(tab);panes[key]=pane;buttons[key]=tab;}
    async function select(key){if(!panes[key])key='content';active=key;selectedTabs.set(String(id),key);for(const [name,pane] of Object.entries(panes)){pane.hidden=name!==key;buttons[name].setAttribute('aria-selected',String(name===key));buttons[name].tabIndex=name===key?0:-1;}if(key!=='content')window.learningDeliveryUI.cleanup();if(loaders[key]&&!loaded.has(key)){loaded.add(key);try{await loaders[key]();}catch(error){loaded.delete(key);panes[key].append(text('p',error.message),button('Retry section',()=>select(key)));}}}
    outline.append(nav,...Object.values(panes));return {panes,select,onOpen:(key,loader)=>{const previous=loaders[key];loaders[key]=async()=>{if(previous)await previous();await loader();};},ready:()=>select(selectedTabs.get(String(id))||'content')};
  }

  async function render() {
    const version = ++outlineRequest;
    const id = picker.value;
    window.learningDeliveryUI.cleanup();
    outline.replaceChildren();
    showLesson=null;courseTabs=null;
    if (!id) { status.textContent = '';outline.append(text('p',viewer?.role==='student'?'Choose an enrolled course to see your progress and continue learning. If no courses are available, ask your institute to enroll you.':'Choose a course to manage its content.')); return; }
    status.textContent = 'Loading course…';
    const path = '/learning/courses/' + id;
    try {
      const { data: course, modules, can_author: author, progress } = await api(path);
      if (version !== outlineRequest) return;
      const lessons = modules.flatMap(module => module.lessons);
      courseTabs=tabsForCourse(id,author);const panes=courseTabs.panes;
      status.textContent = author ? course.status[0].toUpperCase() + course.status.slice(1)
        : lessons.filter(lesson => lesson.completed_at).length + ' of ' + lessons.length + ' lessons completed';
      if (author) {
        const actions = document.createElement('div');
        actions.className = 'learning-actions';
        actions.append(button('Add module', () => edit('Add module', [
          field('title', 'Module title'), field('position', 'Position', nextPosition(modules), 'number'),
        ], data => post(path + '/modules', data))),
        button('Enroll student', () => enroll(path)),
        button('Course visibility', () => edit('Course visibility', [
          field('status', 'Status', course.status, 'select', [['draft', 'Draft'], ['published', 'Published'], ['archived', 'Archived']]),
        ], data => post('/courses/' + id, data, 'PUT'), async () => { await load(); await render(); })));
        panes.content.append(actions);
        if (['organization_owner', 'platform_admin'].includes(viewer.role)) {
          actions.append(button('Assign teacher', () => assignTeacher(path)));
          if (course.status !== 'archived') actions.append(button('Enroll ' + workspaceTerms(viewer.tenant_type).group.toLowerCase(),
            async () => {
              const group = workspaceTerms(viewer.tenant_type).group;
              try {
                const { sections } = await api('/school/register');
                if (!sections.length) { notify('Create a ' + group.toLowerCase() + ' first.'); return; }
                edit('Enroll ' + group.toLowerCase() + ' in course', [
                  field('section_id', group, '', 'select', sections.map(item => [item.id, item.class_name + ' · ' + item.name])),
                  text('p', 'Adds the currently enrolled learners to this course. Run it again to add new learners later.'),
                ], payload => post(path + '/batch-enrollment', payload));
              } catch (failure) {
                notify(failure.message);
              }
            }));
        }
        for(const action of [...actions.children]){if(action.textContent.startsWith('Enroll '))panes.learners.append(action);else if(['Assign teacher','Course visibility'].includes(action.textContent))panes.settings.append(action);else action.classList.add('primary');}
        panes.learners.prepend(text('h3','Course enrollment'),text('p','Enroll individual learners or add everyone from an existing class or batch. Enrollment determines who can open published course content.'));
        panes.settings.prepend(text('h3','Course settings'));
        const gradebook = document.createElement('details');
        const results = document.createElement('div');
        gradebook.className = 'learning-module';
        results.className = 'learning-gradebook-wrap';
        gradebook.append(text('summary', 'Course gradebook'), results);
        gradebook.addEventListener('toggle', () => { if (gradebook.open) renderGradebook(path, results); });
        panes.assessments.append(gradebook);
      }
      if(!author){const previous=[...outline.children];learnerPlayer(course,modules,progress);for(const child of [...outline.children])if(!previous.includes(child))panes.content.append(child);}
      for (const module of author?modules:[]) {
        if (!author && !module.lessons.length) continue;
        const element = document.createElement('article');
        element.className = 'learning-module';
        const heading = document.createElement('h3');
        heading.textContent = module.title;
        element.append(heading);
        for (const lesson of module.lessons) element.append(renderLesson(module, lesson, author));
        if (author) element.append(button('Add lesson', () => lessonEditor(module)));
        panes.content.append(element);
      }
      window.learningDeliveryUI.mount({courseId:id,author,host:panes.content,tabs:courseTabs,api,post,edit,field,text,button,refresh:render});
      courseTabs.onOpen('assessments',async()=>{
        const quizPanel=document.createElement('section');quizPanel.className='learning-module';panes.assessments.append(quizPanel);
        const assessments=window.adminPortal?.modules().modules.find(module=>module.key==='assessments');
        const quizReady=assessments?.enabled===false?Promise.resolve():mountCourseQuizzes(path,quizPanel,author);if(assessments?.enabled===false)quizPanel.remove();
        try{const {data}=await api(path+'/assignments');if(version===outlineRequest)panes.assessments.append(renderAssignments(path,data,author));}catch(failure){if(version===outlineRequest)panes.assessments.append(text('p','Assignments could not be loaded. '+failure.message),button('Retry assignments',()=>render()));}
        await quizReady;
      });
      await courseTabs.ready();

    } catch (failure) {
      if (version === outlineRequest) status.textContent = failure.message;
    }
  }

  async function refreshCourses() {
    const current = picker.value;
    const result = await api(viewer.role === 'student' ? '/learning/mine' : '/courses?per_page=100');
    const courses = viewer.role === 'teacher' ? result.data.filter(course => course.instructor_user_id == viewer.user_id) : result.data;
    picker.replaceChildren(new Option(courses.length ? 'Choose a course…' : 'No courses available', ''),
      ...courses.map(course => new Option(course.title, course.id)));
    if (courses.some(course => String(course.id) === current)) picker.value = current;
    await render();
  }

  form.querySelector('.close').onclick = () => { if (!save.disabled) dialog.close(); };
  dialog.addEventListener('cancel', event => { if (save.disabled) event.preventDefault(); });
  picker.onchange = render;
  const ready = api('/auth/me').then(async identity => {
    if (!['organization_owner', 'platform_admin', 'teacher', 'student'].includes(identity.role)) return;
    viewer = identity;
    panel.hidden = false;
    document.querySelector('a[href="#course-workspace"]').hidden = false;
    if (viewer.role === 'student') document.querySelector('#course-workspace-title').textContent = 'My learning';
    if (['organization_owner', 'platform_admin'].includes(viewer.role)) {
      const teacherButton = document.querySelector('#learning-add-teacher');
      teacherButton.hidden = false;
      teacherButton.onclick = addTeacher;
    }
    await refreshCourses();
    if (viewer.role !== 'student') modal.addEventListener('close', () => refreshCourses().catch(failure => notify(failure.message)));
  }).catch(failure => { status.textContent = failure.message; });
  async function openHomeCourse(item) {
    await ready;
    const id = String(item.course_id);
    if (![...picker.options].some(option => option.value === id)) picker.add(new Option(item.course, id));
    picker.value = id;
    await render();
    if(item.kind!=='lesson')await courseTabs?.select('assessments');
    else await courseTabs?.select('content');
    if (item.kind === 'quiz') {
      const quiz = document.getElementById('course-quiz-' + item.id);
      if (!quiz) throw new Error('This quiz is no longer available. Refresh your agenda.');
      focusHomeDestination(quiz);
      return;
    }
    const detail = document.getElementById((item.kind === 'lesson' ? 'course-lesson-' : 'course-assignment-') + item.id);
    if (!detail) throw new Error('This activity is no longer available. Refresh your overview.');
    if(item.kind==='lesson')showLesson?.(item.id);
    detail.open = true;
    focusHomeDestination(detail.querySelector('summary'));
    if (item.kind === 'grading') detail.querySelector('button')?.click();
  }
  window.learningWorkspaceOpen=openHomeCourse;
  homeActions.lesson = homeActions.assignment = homeActions.grading = homeActions.quiz = openHomeCourse;
})();
