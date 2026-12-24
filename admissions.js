(() => {
  if (!token || !tenant) return;
  const panel = document.querySelector('#admissions');
  const dialog = document.querySelector('#admissions-dialog');
  const form = document.querySelector('#admissions-form');
  const title = document.querySelector('#admissions-dialog-title');
  const fields = document.querySelector('#admissions-fields');
  const details = document.querySelector('#admissions-detail');
  const error = document.querySelector('#admissions-error');
  const submit = form.querySelector('[type="submit"]');
  const filter = document.querySelector('#admissions-filter');
  const status = document.querySelector('#admissions-status');
  const rows = document.querySelector('#admissions-list');
  const previous = document.querySelector('#admissions-prev');
  const next = document.querySelector('#admissions-next');
  const addButton = document.querySelector('#admissions-new');
  const intakeButton = document.querySelector('#admissions-intake');
  const labels = { submitted: 'Submitted', admitted: 'Admitted', rejected: 'Rejected' };
  const documentTypes = { identity: 'Identity document', academic_record: 'Academic record', other: 'Supporting document' };
  let page = 1;
  let request = 0;
  let pending = false;
  let supplemental=[];
  function clearSupplemental(){for(const item of supplemental)item.dispose();supplemental=[];}

  function field(name, label, options = {}) {
    const element = document.createElement('label');
    element.className = 'form-field';
    element.textContent = label;
    const input = document.createElement(options.choices ? 'select' : options.multiline ? 'textarea' : 'input');
    input.name = name;
    input.setAttribute('aria-label', label);
    input.required = options.required ?? false;
    if (options.choices) {
      input.add(new Option('Choose…', ''));
      options.choices.forEach(([id, text]) => input.add(new Option(text, id)));
    } else if (!options.multiline) {
      input.type = options.type || 'text';
    }
    if (options.max) input.maxLength = options.max;
    if (options.min) input.minLength = options.min;
    if (options.type === 'password') input.autocomplete = 'new-password';
    element.append(input);
    return element;
  }

  function open(titleText) {
    clearSupplemental();
    title.textContent = titleText;
    clearFormErrors(form);
    fields.replaceChildren();
    details.replaceChildren();
    error.hidden = true;
    submit.hidden = true;
    if (!dialog.open) dialog.showModal();
  }

  function paragraph(label, value) {
    const element = document.createElement('p');
    element.textContent = label + ': ' + value;
    return element;
  }

  function renderDocuments(path, documents, canReview) {
    if (!documents.length) return;
    const heading = document.createElement('strong');
    heading.textContent = 'Application documents';
    details.append(heading);
    for (const documentRecord of documents) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'text-button admission-file';
      button.textContent = 'Download ' + documentRecord.original_name;
      const size = Math.max(1, Math.ceil(documentRecord.size_bytes / 1024));
      const type = documentTypes[documentRecord.document_type] || 'Document';
      details.append(paragraph(type, size + ' KB'), button);
      details.append(paragraph('Document review', documentRecord.review_status || 'pending'));
      if (documentRecord.review_note) details.append(paragraph('Feedback', documentRecord.review_note));
      if (canReview) {
        const feedback = document.createElement('label');
        feedback.textContent = 'Review feedback for ' + documentRecord.original_name;
        const input = document.createElement('textarea'); input.maxLength = 2000;
        feedback.append(input); details.append(feedback);
        for (const [state, label] of [['accepted', 'Accept'], ['rejected', 'Reject']]) {
          const review = document.createElement('button'); review.type = 'button';
          review.textContent = label + ' ' + documentRecord.original_name;
          review.onclick = async () => {
            review.disabled = true;
            try {
              await api(path + '/documents/' + documentRecord.id + '/review', {
                method: 'POST', body: JSON.stringify({ revision: Number(documentRecord.revision), status: state, note: input.value }),
              });
              notify('Document review saved'); await reviewApplication(Number(path.split('/').pop()));
            } catch (failure) { notify(failure.message); }
            finally { review.disabled = false; }
          };
          details.append(review);
        }
      }
      button.onclick = async () => {
        button.disabled = true;
        try {
          const response = await fetch('/api/v1' + path + '/documents/' + documentRecord.id, {
            headers: { Authorization: 'Bearer ' + token, 'X-Tenant-Slug': tenant },
          });
          if (!response.ok) throw new Error('The document could not be downloaded.');
          const url = URL.createObjectURL(await response.blob());
          const link = document.createElement('a');
          link.href = url;
          link.download = documentRecord.original_name;
          link.click();
          setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch (failure) {
          notify(failure.message);
        } finally {
          button.disabled = false;
        }
      };
    }
  }

  async function refresh() {
    const version = ++request;
    status.textContent = 'Loading applications…';
    const params = new URLSearchParams({ page });
    if (filter.value) params.set('status', filter.value);
    try {
      const result = await api('/admissions?' + params);
      if (version !== request) return;
      rows.replaceChildren();
      status.textContent = result.meta.total ? result.meta.total + ' applications' : 'No applications for this view.';
      for (const item of result.data) {
        const row = document.createElement('div');
        row.className = 'admissions-row';
        const name = document.createElement('span');
        name.textContent = item.applicant_name;
        const summary = document.createElement('small');
        summary.textContent = [item.application_number, item.requested_grade, labels[item.status] || item.status].join(' · ');
        name.append(summary);
        const review = document.createElement('button');
        review.className = 'text-button';
        review.type = 'button';
        review.textContent = 'Review';
        review.setAttribute('aria-label', 'Review ' + item.applicant_name);
        review.onclick = () => reviewApplication(item.id);
        row.append(name, review);
        rows.append(row);
      }
      previous.disabled = page === 1;
      next.disabled = page * result.meta.per_page >= result.meta.total;
      document.querySelector('#admissions-pages').hidden = previous.disabled && next.disabled;
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }

  function save(path, buttonLabel, onSaved, method = 'POST', payload = data => data) {
    submit.textContent = buttonLabel;
    submit.hidden = false;
    form.onsubmit = async event => {
      event.preventDefault();
      if (pending) return;
      pending = true;
      submit.disabled = true;
      error.hidden = true;
      clearFormErrors(form);
      try {
        const body=await payload(Object.fromEntries(new FormData(form)));
        await api(typeof path === 'function' ? path() : path, {
          method, body: JSON.stringify(body),
        });
        dialog.close();
        notify(buttonLabel==='Grant course access'?'Course access saved. The learner can open assigned courses in My learning.':buttonLabel==='Complete admission'?'Admission completed. Enrollment and any reviewed installment invoices are saved.':method === 'PUT' ? 'Intake setting saved' : 'Application saved');
        await refresh();
        await onSaved();
      } catch (failure) {
        showFormErrors(form, error, failure);
      } finally {
        pending = false;
        submit.disabled = false;
      }
    };
  }

  async function configureIntake() {
    intakeButton.disabled = true;
    try {
      const { data: years } = await api('/admissions/intakes');
      open('Public admissions intake');
      if (!years.length) {
        details.append(paragraph('Academic setup', 'Add an academic year before opening public intake.'));
        return;
      }
      details.append(paragraph('Applicant access', 'Only open academic years appear on the public application form.'));
      const year = field('academic_year_id', 'Academic year', { required: true, choices: years.map(record => [
        record.id, record.name + (Number(record.is_open) && record.status !== 'closed' ? ' · Open' : ' · Closed'),
      ]) });
      const state = field('is_open', 'Public intake', { required: true, choices: [['open', 'Open'], ['closed', 'Closed']] });
      fields.append(year, state);
      const yearInput = year.querySelector('select');
      yearInput.onchange = () => {
        const record = years.find(item => String(item.id) === yearInput.value);
        const stateInput = state.querySelector('select');
        stateInput.value = record ? (Number(record.is_open) && record.status !== 'closed' ? 'open' : 'closed') : '';
        stateInput.querySelector('[value="open"]').disabled = record?.status === 'closed';
      };
      save(() => '/admissions/intakes/' + yearInput.value, 'Save intake', () => {}, 'PUT',
        data => ({ is_open: data.is_open === 'open' }));
    } catch (failure) {
      notify(failure.message);
    } finally {
      intakeButton.disabled = false;
    }
  }

  async function newApplication() {
    addButton.disabled = true;
    try {
      const { data: years } = await api('/academic-years');
      open('New application');
      if (!years.length) {
        details.append(paragraph('Academic setup', 'Add an academic year before creating an application.'));
        return;
      }
      const guardian = document.createElement('fieldset');
      const heading = document.createElement('legend');
      heading.textContent = 'Guardian contact (optional)';
      guardian.append(heading, field('guardian_name', 'Guardian name', { max: 180 }),
        field('relationship', 'Relationship', { max: 40 }),
        field('guardian_email', 'Guardian email', { type: 'email', max: 254 }),
        field('guardian_phone', 'Guardian phone', { type: 'tel', max: 40 }));
      fields.append(
        field('applicant_name', 'Applicant name', { required: true, min: 2, max: 180 }),
        field('applicant_email', 'Applicant email', { required: true, type: 'email', max: 254 }),
        field('date_of_birth', 'Date of birth (optional)', { type: 'date' }),
        field('academic_year_id', 'Academic year', { required: true, choices: years.map(year => [year.id, year.name]) }),
        field('requested_grade', 'Requested grade', { required: true, max: 40 }),
        guardian,
      );
      save('/admissions', 'Save application', () => {
        page = 1;
        filter.value = '';
        document.dispatchEvent(new Event('home:refresh'));
      });
    } catch (failure) {
      notify(failure.message);
    } finally {
      addButton.disabled = false;
    }
  }

  async function assignCourses(id){
    const version=++request;open('Assign learning courses');
    const introduction=paragraph('Course access','Choose published courses for this admitted learner. Existing memberships are retained. This action does not collect fees or grant every course.');details.append(introduction);
    const selected=new Map();let coursePage=1,search='',generation=0,reviewed=false,key=crypto.randomUUID();
    const searchField=field('course_search','Find published course',{max:100});const searchInput=searchField.querySelector('input');searchInput.type='search';
    const find=document.createElement('button');find.type='button';find.textContent='Search courses';
    const refreshButton=document.createElement('button');refreshButton.type='button';refreshButton.textContent='Refresh course selection';
    const list=document.createElement('div');list.className='admission-course-list';list.setAttribute('aria-label','Available learning courses');
    const selectedStatus=document.createElement('p');selectedStatus.setAttribute('role','status');
    const pages=document.createElement('div');pages.className='learning-actions';
    const before=document.createElement('button');before.type='button';before.textContent='Previous courses';const after=document.createElement('button');after.type='button';after.textContent='Next courses';pages.append(before,after);
    const reviewButton=document.createElement('button');reviewButton.type='button';reviewButton.textContent='Review selected courses';
    const review=document.createElement('section');review.className='admission-course-review';review.setAttribute('aria-label','Course access review');
    const history=document.createElement('details');history.className='admission-course-history';const historyTitle=document.createElement('summary');historyTitle.textContent='Recent course assignments';history.append(historyTitle);
    fields.append(searchField,find,refreshButton,list,selectedStatus,pages,reviewButton,review,history);
    function invalidate(){reviewed=false;review.replaceChildren();selectedStatus.textContent=selected.size+' of 25 courses selected';}
    async function fetchCourses(){
      const current=++generation;submit.disabled=true;list.textContent='Loading published courses...';before.disabled=after.disabled=true;
      try{
        const result=await api('/admissions/'+id+'/courses?'+new URLSearchParams({page:coursePage,search}));if(current!==generation||version!==request||!dialog.open)return;
        introduction.textContent=result.student.display_name+': choose published courses, review the selection and confirm access. Existing memberships are retained; no fees are collected.';
        list.replaceChildren();
        if(!result.data.length)list.append(paragraph('Courses','No published courses match this view. Publish a course in the course catalogue, or change the search.'));
        for(const course of result.data){
          const label=document.createElement('label');label.className='admission-course-option';const input=document.createElement('input');input.type='checkbox';input.checked=course.enrolled||selected.has(course.id);input.disabled=course.enrolled;input.setAttribute('aria-label','Select course '+course.title);
          const info=document.createElement('span');const name=document.createElement('strong');name.textContent=course.title;const state=document.createElement('small');state.textContent=course.enrolled?'Already enrolled':'Published | ready to assign';info.append(name,state);label.append(input,info);list.append(label);
          input.onchange=()=>{if(input.checked&&selected.size>=25){input.checked=false;notify('Select up to 25 courses per assignment.');return;}if(input.checked)selected.set(course.id,course);else selected.delete(course.id);invalidate();};
        }
        before.disabled=coursePage===1;after.disabled=coursePage*result.meta.per_page>=result.meta.total;
        history.replaceChildren(historyTitle);for(const receipt of result.recent_assignments)history.append(paragraph('Assignment #'+receipt.id,receipt.created_at+' | '+receipt.courses.map(course=>course.title+(course.already_enrolled?' (already enrolled)':'')).join(', ')));if(!result.recent_assignments.length)history.append(paragraph('History','No course assignments recorded through this admission yet.'));
      }catch(failure){if(current===generation){list.replaceChildren(paragraph('Unable to load courses',failure.message));}}
      finally{if(current===generation&&version===request&&dialog.open)submit.disabled=pending;}
    }
    find.onclick=()=>{search=searchInput.value.trim();coursePage=1;fetchCourses();};searchInput.onkeydown=event=>{if(event.key==='Enter'){event.preventDefault();find.click();}};
    refreshButton.onclick=()=>{selected.clear();invalidate();coursePage=1;fetchCourses();};before.onclick=()=>{coursePage--;fetchCourses();};after.onclick=()=>{coursePage++;fetchCourses();};
    reviewButton.onclick=()=>{
      invalidate();if(!selected.size){notify('Select at least one published course.');return;}
      reviewed=true;key=crypto.randomUUID();review.append(paragraph('Confirm course access','This learner will receive access to these '+selected.size+' selected courses:'));
      const titles=document.createElement('ul');for(const course of selected.values()){const item=document.createElement('li');item.textContent=course.title;titles.append(item);}review.append(titles);
      const label=document.createElement('label');const confirm=document.createElement('input');confirm.type='checkbox';confirm.name='confirm_course_access';label.append(confirm,document.createTextNode('I reviewed these courses and want to grant learning access.'));review.append(label);
    };
    invalidate();
    save('/admissions/'+id+'/courses','Grant course access',()=>assignCourses(id),'POST',()=>{
      if(!reviewed||!form.elements.namedItem('confirm_course_access')?.checked)throw new Error('Review the selected courses and confirm access before saving.');
      return {request_key:key,confirmed:true,courses:[...selected.values()].map(course=>({id:course.id,review_token:course.review_token}))};
    });
    await fetchCourses();
  }

  async function reviewApplication(id) {
    const version = ++request;
    try {
      const path = '/admissions/' + id;
      const { data, guardians, history, documents, checklist = [], document_reviews = [], completion = {} } = await api(path);
      if (version !== request) return;
      open(data.applicant_name);
      details.append(paragraph('Application', data.application_number), paragraph('Email', data.applicant_email),
        paragraph('Requested grade', data.requested_grade), paragraph('Status', labels[data.status] || data.status));
      if (data.date_of_birth) details.append(paragraph('Date of birth', data.date_of_birth));
      for (const guardian of guardians) {
        details.append(paragraph('Guardian', [guardian.guardian_name, guardian.relationship, guardian.email, guardian.phone].filter(Boolean).join(' · ')));
      }
      details.append(paragraph('Required document checklist', checklist.length ? checklist.map(item => (documentTypes[item.type] || item.type) + ': ' + (item.accepted ? 'Accepted' : 'Needs accepted document')).join(' | ') : 'No mandatory documents configured for this application.'));
      if (data.status === 'submitted') {
        const requirements = document.createElement('fieldset'); const legend = document.createElement('legend');
        legend.textContent = 'Required documents before admission'; requirements.append(legend);
        for (const [type, label] of Object.entries(documentTypes)) {
          const option = document.createElement('label'); const checkbox = document.createElement('input');
          checkbox.type = 'checkbox'; checkbox.value = type; checkbox.checked = (data.required_document_types || []).includes(type);
          option.append(checkbox, document.createTextNode(label)); requirements.append(option);
        }
        const saveRequirements = document.createElement('button'); saveRequirements.type = 'button'; saveRequirements.textContent = 'Save document requirements';
        saveRequirements.onclick = async () => {
          saveRequirements.disabled = true;
          try { await api(path + '/document-requirements', { method: 'PUT', body: JSON.stringify({ expected: data.required_document_types || [], required: [...requirements.querySelectorAll('input:checked')].map(input => input.value) }) }); notify('Document requirements saved'); await reviewApplication(id); }
          catch (failure) { notify(failure.message); }
          finally { saveRequirements.disabled = false; }
        };
        requirements.append(saveRequirements); details.append(requirements);
      }
      renderDocuments(path, documents, data.status === 'submitted');
      for (const review of document_reviews) details.append(paragraph('Document history', [review.created_at, review.original_name, review.status, review.note].filter(Boolean).join(' | ')));
      const access = document.createElement('button'); access.type = 'button'; access.textContent = 'Generate or replace applicant access code';
      access.onclick = async () => {
        if (!confirm('Generate a new private access code? Any earlier code will stop working.')) return;
        access.disabled = true;
        try { const result = await api(path + '/tracking-code', { method: 'POST', body: '{}' }); details.append(paragraph('Private access code - share securely with the applicant', result.tracking_code)); }
        catch (failure) { notify(failure.message); }
        finally { access.disabled = false; }
      };
      details.append(access);
      for (const event of history) {
        details.append(paragraph(labels[event.to_status] || event.to_status, [event.created_at, event.note].filter(Boolean).join(' · ')));
      }
      if (data.status !== 'submitted') {
        if(data.status==='admitted'){
          details.append(paragraph('Admission complete','Enrollment #'+data.enrollment_id+(completion.fee_plan_assignment_id?' · Fee assignment #'+completion.fee_plan_assignment_id:' · No fee plan assigned during admission.')));
          const assign=document.createElement('button');assign.type='button';assign.className='primary';assign.textContent='Assign learning courses';assign.onclick=()=>assignCourses(id);details.append(assign,paragraph('Learning access','Section enrollment does not automatically enroll this learner in learning courses. Review and assign the intended courses.'));
          for(const [label,module] of [['Open learning courses','course-workspace'],['Open fee plans','fee-plans']]){
            if(module==='fee-plans'&&!completion.finance_enabled)continue;
            const button=document.createElement('button');button.type='button';button.textContent=label;button.onclick=async()=>{dialog.close();await window.adminPortal?.navigate(module);};details.append(button);
          }
        }
        return;
      }
      const guide=document.createElement('section');guide.className='admission-completion-guide';guide.setAttribute('aria-label','Admission completion checklist');
      const guideTitle=document.createElement('h3');guideTitle.textContent='Complete admission';guide.append(guideTitle);
      const missing=checklist.filter(item=>!item.accepted);
      guide.append(paragraph('1. Documents',missing.length?'Accept required documents: '+missing.map(item=>documentTypes[item.type]||item.type).join(', '):'Ready — required documents are accepted.'),paragraph('2. Learner account',completion.account_conflict?'Resolve the email conflict before admission.':completion.needs_learner_account?'Enter a student number, temporary password and any additional learner fields.':'Existing learner account will be reused.'),paragraph('3. Enrollment','Choose the matching section and enrollment date.'),paragraph('4. Fees',completion.finance_enabled?'Optionally review a fee plan before saving. No payment is collected.':'Finance is not enabled. Admission can proceed without invoices.'));
      details.prepend(guide);
      const decision = field('decision', 'Decision', { required: true, choices: [['admit', 'Admit and enroll'], ['reject', 'Reject']] });
      const note = field('note', 'Review note', { multiline: true, max: 2000 });
      fields.append(decision, note);
      const enrollment = document.createElement('fieldset');
      enrollment.hidden = true;
      enrollment.disabled = true;
      const heading = document.createElement('legend');
      heading.textContent = 'Enrollment';
      fields.append(enrollment);
      decision.querySelector('select').onchange = () => {
        const admitted = form.elements.namedItem('decision').value === 'admit';
        enrollment.hidden = !admitted;
        enrollment.disabled = !admitted;
        form.elements.namedItem('note').required = form.elements.namedItem('decision').value === 'reject';
      };
      const school = await api('/school/register');
      if (version !== request || !dialog.open) return;
      const sections = school.sections.filter(section => String(section.academic_year_id) === String(data.academic_year_id)
        && section.grade_level.toLowerCase() === data.requested_grade.toLowerCase());
      enrollment.append(heading, field('section_id', 'Section', { required: true,
        choices: sections.map(section => [section.id, section.class_name + ' · ' + section.name]) }),
      field('enrolled_on', 'Enrollment date', { required: true, type: 'date' }),
      field('student_number', 'Student number (new students)', { max: 60 }),
      field('password', 'Temporary password (new students)', { type: 'password', min: 12, max: 72 }));
      if (!sections.length) enrollment.append(paragraph('Section setup', 'Add a section for this academic year and grade.'));
      const blockers=checklist.some(item=>!item.accepted)||completion.account_conflict||!sections.length;
      const admitOption=decision.querySelector('option[value="admit"]');admitOption.disabled=Boolean(blockers);
      if(blockers)guide.append(paragraph('Action needed','Resolve the highlighted document, account or section setup before admitting. Rejection remains available.'));
      form.elements.namedItem('enrolled_on').value=new Date().toISOString().slice(0,10);
      for(const name of ['student_number','password']){const input=form.elements.namedItem(name);input.required=Boolean(completion.needs_learner_account);if(!completion.needs_learner_account)input.closest('label').hidden=true;}
      let learnerFields=null;let invoiceFields=null;let quote=null;let feeGeneration=0;const uploads=new Set();
      const busy=(name,value)=>{if(value)uploads.add(name);else uploads.delete(name);submit.disabled=pending||uploads.size>0;};
      if(completion.needs_learner_account&&window.mountSupplementalFields){
        const host=document.createElement('div');enrollment.append(host);busy('learner',true);
        try{learnerFields=await window.mountSupplementalFields(host,'learner',value=>busy('learner',value));if(version!==request||!dialog.open){learnerFields.dispose();return;}supplemental.push(learnerFields);}
        catch(failure){host.textContent='Learner additional fields could not load. Reopen this application to retry.';uploads.add('learner-error');notify(failure.message);}
      }
      const feeGroup=document.createElement('fieldset');feeGroup.className='admission-fee-review';enrollment.append(feeGroup);
      const feeLegend=document.createElement('legend');feeLegend.textContent='Optional fee plan';feeGroup.append(feeLegend);
      const planSelect=field('admission_plan_id','Admission fee plan',{choices:[]});const planInput=planSelect.querySelector('select');planInput.options[0].text='No fee plan — enroll only';
      const startField=field('admission_start_on','Fee plan start date',{type:'date'}),issueField=field('admission_issued_on','Invoice issue date',{type:'date'});
      const startInput=startField.querySelector('input'),issueInput=issueField.querySelector('input');startInput.value=issueInput.value=new Date().toISOString().slice(0,10);
      const review=document.createElement('button');review.type='button';review.textContent='Review admission fee schedule';
      const schedule=document.createElement('div');schedule.className='admission-fee-schedule';schedule.setAttribute('aria-live','polite');
      let plans=[];const invalidate=()=>{feeGeneration++;quote=null;invoiceFields?.dispose();invoiceFields=null;schedule.replaceChildren();};
      for(const input of [planInput,startInput,issueInput])input.addEventListener('change',()=>{invalidate();startInput.required=issueInput.required=Boolean(planInput.value);});
      if(completion.finance_enabled){
        feeGroup.append(planSelect,startField,issueField,review,schedule);
        try{const first=await api('/fee-plans');plans=[...first.data];for(let page=2;page<=Math.ceil(first.meta.total/25);page++)plans.push(...(await api('/fee-plans?page='+page)).data);if(version!==request||!dialog.open)return;for(const plan of plans.filter(item=>!Number(item.archived)))planInput.add(new Option(plan.name+' · '+plan.currency,plan.id));if(planInput.options.length===1)feeGroup.append(paragraph('Fee setup','No available plans. You can complete admission without invoices and assign a plan later in Fee plans.'));}
        catch(failure){feeGroup.append(paragraph('Fee plans unavailable',failure.message+' Reopen this application to retry, or proceed without invoices.'));}
      }else{feeGroup.append(paragraph('Fees','Finance is not enabled; no invoices will be created.'));}
      review.onclick=async()=>{
        if(!planInput.value){notify('Choose a fee plan to review.');return;}
        invalidate();const generation=feeGeneration;review.disabled=true;busy('quote',true);
        try{
          const plan=plans.find(item=>String(item.id)===planInput.value);
          const result=await api(path+'/fee-quote',{method:'POST',body:JSON.stringify({plan_id:Number(plan.id),revision:Number(plan.revision),start_on:startInput.value,issued_on:issueInput.value})});
          if(generation!==feeGeneration||version!==request||!dialog.open)return;
          quote=result;schedule.append(paragraph('Reviewed fee plan',result.name+' · '+result.currency+' '+result.total));
          const table=document.createElement('table');const caption=document.createElement('caption');caption.textContent='Installment schedule';table.append(caption);
          const head=table.createTHead().insertRow();for(const label of ['Installment','Due date','Amount']){const cell=document.createElement('th');cell.textContent=label;head.append(cell);}
          const body=table.createTBody();for(const line of result.schedule){const row=body.insertRow();for(const value of [line.label,line.due_on,result.currency+' '+line.amount])row.insertCell().textContent=value;}schedule.append(table);
          const host=document.createElement('div');schedule.append(host);
          if(window.mountSupplementalFields){const mounted=await window.mountSupplementalFields(host,'invoice',value=>busy('invoice',value));if(generation!==feeGeneration||version!==request||!dialog.open){mounted.dispose();return;}invoiceFields=mounted;supplemental.push(mounted);}
          const confirm=document.createElement('label');const checkbox=document.createElement('input');checkbox.type='checkbox';checkbox.name='admission_fee_confirmed';confirm.append(checkbox,document.createTextNode('I reviewed the applicant, installment dates and total.'));schedule.append(confirm,paragraph('On completion','Enrollment and '+result.schedule.length+' invoices will be saved together. No payment will be collected.'));
        }catch(failure){quote=null;schedule.replaceChildren(paragraph('Unable to review fee schedule',failure.message));}
        finally{review.disabled=false;busy('quote',false);}
      };
      const requestKey=crypto.randomUUID();

      save(path + '/decision', 'Complete admission', () => {
        document.dispatchEvent(new Event('home:refresh'));
        const admitted=form.elements.namedItem('decision')?.value==='admit';load();if(admitted)return reviewApplication(id);
      },'POST',values=>{
        if(uploads.size)throw new Error('Wait for additional fields to load or uploads to finish.');
        const result={decision:values.decision,note:values.note||'',request_key:requestKey};
        if(values.decision==='admit'){
          result.section_id=Number(values.section_id);result.enrolled_on=values.enrolled_on;result.student_number=values.student_number||'';result.password=values.password||'';
          if(learnerFields)result.custom_forms=learnerFields.collect();
          if(planInput.value){
            if(!quote||!form.elements.namedItem('admission_fee_confirmed')?.checked)throw new Error('Review the selected fee schedule and confirm its dates and total before completing admission.');
            result.fee_plan={plan_id:quote.plan_id,revision:quote.plan_revision,start_on:quote.start_on,issued_on:quote.issued_on,confirmed:true,custom_forms:invoiceFields?.collect()||{}};
          }
        }
        return result;
      });
    } catch (failure) {
      if (version === request) notify(failure.message);
    }
  }

  form.querySelector('.close').onclick = () => { if (!pending) dialog.close(); };
  dialog.addEventListener('close',()=>{clearSupplemental();});
  dialog.addEventListener('cancel', event => { if (pending) event.preventDefault(); });
  filter.onchange = () => { page = 1; refresh(); };
  previous.onclick = () => { page--; refresh(); };
  next.onclick = () => { page++; refresh(); };
  addButton.onclick = newApplication;
  intakeButton.onclick = configureIntake;
  const ready = api('/auth/me').then(({ role }) => {
    if (!['organization_owner', 'platform_admin'].includes(role)) return;
    panel.hidden = false;
    document.querySelector('a[href="#admissions"]').hidden = false;
    document.querySelector('#admissions-public-link').href = '/admissions/' + encodeURIComponent(tenant);
    return refresh();
  }).catch(() => {});
  homeActions.admissions = async () => {
    await ready;
    filter.value = 'submitted';
    page = 1;
    await refresh();
    focusHomeDestination(filter);
  };
})();
