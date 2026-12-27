(() => {
  if (!token || !tenant) return;
  const panel = document.querySelector('#finance');
  const list = document.querySelector('#fees-list');
  const status = document.querySelector('#fees-status');
  const issue = document.querySelector('#fees-create');
  const dialog = document.querySelector('#fees-dialog');
  const form = document.querySelector('#fees-form');
  const controls = document.querySelector('#fees-controls');
  const submit = form.querySelector('[type="submit"]');
  const summary = form.querySelector('.form-error');
  const previous = document.querySelector('#fees-prev');
  const next = document.querySelector('#fees-next');
  let manage = false;
  let closeGuard = null;
  let dialogGeneration = 0;
  let page = 1;
  let version = 0;
  const apiRoot = '/fees/invoices';
  const money = (currency, decimal) => currency + ' ' + decimal;
  const today = () => new Date().toISOString().slice(0, 10);

  function node(tag, text) {
    const element = document.createElement(tag);
    if (text !== undefined) element.textContent = text;
    return element;
  }

  function button(label, action) {
    const element = node('button', label);
    element.className = 'text-button';
    element.type = 'button';
    element.onclick = action;
    return element;
  }

  function field(name, label, { type = 'text', options, value = '', maxLength } = {}) {
    const wrapper = node('label', label);
    wrapper.className = 'form-field';
    const input = node(options ? 'select' : 'input');
    input.name = name;
    input.setAttribute('aria-label', label);
    input.required = true;
    if (options) {
      input.add(new Option('Choose…', ''));
      options.forEach(([key, title]) => input.add(new Option(title, key)));
    } else {
      input.type = type;
    }
    if (type === 'number') {
      input.min = '0.01';
      input.max = '9999999999.99';
      input.step = '0.01';
    }
    if (maxLength) input.maxLength = maxLength;
    input.value = value;
    wrapper.append(input);
    return wrapper;
  }

  function open(title, fields, onSubmit = null, label = 'Save', supplementalSeed = {}) {
    form.dynamicSeed = supplementalSeed;
    dialogGeneration++; closeGuard = null; controls.hidden = false; form.querySelector('[data-invoice-review]')?.remove();
    document.querySelector('#fees-dialog-title').textContent = title;
    clearFormErrors(form);
    controls.replaceChildren(...fields);
    summary.hidden = true;
    submit.hidden = !onSubmit;
    submit.textContent = label;
    form.onsubmit = async event => {
      event.preventDefault();
      if (!onSubmit || submit.disabled) return;
      submit.disabled = true;
      clearFormErrors(form);
      summary.hidden = true;
      try {
        const outcome = await onSubmit(Object.fromEntries(new FormData(form)));
        if (outcome === false) return;
        dialog.close();
        notify('Saved');
        await loadInvoices();
      } catch (failure) {
        showFormErrors(form, summary, failure);
      } finally {
        submit.disabled = false;
      }
    };
    if (!dialog.open) dialog.showModal(); else window.refreshSupplementalFields?.(form);
  }

  function post(path, data) {
    return api(path, { method: 'POST', body: JSON.stringify(data) });
  }

  // Pending receipts remain only in this page's memory and are bound to its account.
  const activeAccount = () => localStorage.getItem('eduverse_token') === token && localStorage.getItem('eduverse_tenant') === tenant;
  const pendingInvoice = () => {
    const saved = window.eduversePendingInvoice;
    return activeAccount() && saved?.token === token && saved?.tenant === tenant ? saved : null;
  };
  window.addEventListener('beforeunload', event => { if (pendingInvoice()) { event.preventDefault(); event.returnValue = ''; } });
  function invoiceSummary(snapshot) {
    const card = node('section'); card.className = 'operations-card';
    card.append(node('h3', 'Review invoice'), node('p', snapshot.learner),
      node('p', 'Issue date: ' + snapshot.body.issued_on), node('p', 'Due date: ' + snapshot.body.due_on));
    snapshot.body.items.forEach(item => card.append(node('p', item.description + ': ' + snapshot.body.currency + ' ' + item.amount)));
    card.append(node('strong', 'Invoice total: ' + snapshot.body.currency + ' ' + snapshot.total),
      node('p', 'Issuing creates a balance and an in-app alert. It does not collect payment.'));
    if (snapshot.additional) card.append(snapshot.additional.cloneNode(true));
    return card;
  }
  function additionalReview() {
    const host = form.querySelector('.df-extension-host'); if (!host) return null;
    const copy = host.cloneNode(true); copy.className = 'invoice-additional-review'; copy.removeAttribute('hidden');
    copy.querySelectorAll('input,select,textarea').forEach(input => {
      const value = input.type === 'file' ? '' : ['checkbox','radio'].includes(input.type) ? (input.checked ? 'Yes' : 'No') : input.tagName === 'SELECT' ? [...input.selectedOptions].map(row => row.textContent).join(', ') : input.value;
      input.replaceWith(node('span', value || '—'));
    });
    copy.querySelectorAll('button').forEach(button => button.replaceWith(node('span', button.textContent)));
    copy.querySelectorAll('[id],[for],[name],a').forEach(element => { element.removeAttribute('id'); element.removeAttribute('for'); element.removeAttribute('name'); element.removeAttribute('href'); });
    return copy;
  }
  function reviewTerms(data, lines) {
    if (!data.student_id || !data.issued_on || !data.due_on || data.due_on < data.issued_on) throw new Error('Choose a learner and real issue/due dates. Due date cannot precede issue date.');
    let total = 0n;
    const items = [...lines.querySelectorAll('.fee-line')].map(row => {
      const [description, amount] = row.querySelectorAll('input'); const label = description.value.trim(), value = amount.value.trim();
      if (!label || [...label].length > 180 || !/^\d{1,10}(?:\.\d{1,2})?$/.test(value)) throw new Error('Each item requires a description and positive amount with at most two decimal places.');
      const [whole, fraction = ''] = value.split('.'), minor = BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
      if (minor <= 0n) throw new Error('Each charge must be greater than zero.'); total += minor;
      if (total > 999999999999n) throw new Error('Invoice total exceeds the supported limit.');
      return {description:label, amount:String(minor / 100n) + '.' + String(minor % 100n).padStart(2, '0')};
    });
    if (!items.length || items.length > 20) throw new Error('Use one to twenty invoice items.');
    return {body:{student_id:Number(data.student_id), issued_on:data.issued_on, due_on:data.due_on, currency:data.currency, items}, total:String(total / 100n) + '.' + String(total % 100n).padStart(2, '0')};
  }
  function showInvoiceSaved(result, snapshot) {
    if (!activeAccount()) throw new Error('Your sign-in changed. Reload before continuing.');
    if (!result?.id || !result.invoice_number || result.total !== snapshot.total) throw new Error('The invoice was not fully confirmed. Retry the exact request.');
    window.eduversePendingInvoice = null; closeGuard = null;
    const card = node('section'); card.className = 'operations-card'; card.setAttribute('role','status');
    card.append(node('h3','Invoice saved'), node('p',result.invoice_number), node('p','Total: ' + snapshot.body.currency + ' ' + result.total),
      node('p','No payment has been collected.'), button('Open saved invoice',()=>viewInvoice(result.id)));
    form.querySelector('.df-extension-host')?.setAttribute('hidden','');
    controls.replaceChildren(card); controls.hidden = false; submit.hidden = true;
    form.querySelector('[data-invoice-review]')?.remove();
    page = 1; loadInvoices(); notify('Invoice issued and saved.');
  }
  async function sendReviewedInvoice(snapshot) {
    if (!activeAccount()) throw new Error('Your sign-in changed. Reload before issuing an invoice.');
    window.eduversePendingInvoice = snapshot;
    form.querySelector('[data-invoice-review] button')?.setAttribute('disabled','');
    try { const result = await post(apiRoot, snapshot.body); showInvoiceSaved(result, snapshot); }
    catch (failure) {
      const rejected = [400,403,404,409,410,413,422,429].includes(failure.status);
      if (rejected) {
        window.eduversePendingInvoice = null;
        (form.querySelector('[data-invoice-review]') || controls).append(button('Return to invoice editor',()=>createInvoice(snapshot.body,snapshot.learner)));
        submit.hidden = true;
      } else submit.textContent = 'Retry same invoice request';
      if (rejected) form.querySelector('[data-invoice-review] button')?.removeAttribute('disabled');
      failure.message += rejected ? ' No new invoice was confirmed. Return to the editor and check the fields.' : ' The result is uncertain. Retry this exact request; do not issue a second invoice.';
      throw failure;
    }
    return false;
  }
  function resumeInvoice(snapshot) {
    open('Review invoice', [invoiceSummary(snapshot), node('p','A previous save was not confirmed. Retry returns the original invoice without creating another one.')], () => sendReviewedInvoice(snapshot), 'Retry same invoice request');
  }
  async function createInvoice(seed = null, learnerLabel = '') {
    if (!activeAccount()) { notify('Your sign-in changed. Reload before issuing an invoice.'); return; }
    if (pendingInvoice()) { resumeInvoice(pendingInvoice()); return; }
    issue.disabled = true;
    try {
      const { data, default_currency } = await api('/fees/students?search=');
      if (!data.length) { notify('Add a student before issuing an invoice.'); return; }
      const lines = node('fieldset'); lines.className = 'fee-lines'; lines.append(node('legend', 'Invoice items'));
      let sequence = 0, snapshot = null;
      const add = button('Add line item', () => addLine(true));
      function addLine(focus = false, initial = {}) {
        const line = node('div'); line.className = 'fee-line'; sequence++;
        const description = field('description_' + sequence, 'Description', {maxLength:180,value:initial.description || ''});
        const amount = field('amount_' + sequence, 'Amount', {type:'number',value:initial.amount || ''});
        line.append(description, amount);
        if (sequence > 1) line.append(button('Remove line', () => { line.remove(); add.disabled = false; add.focus(); }));
        lines.insertBefore(line, add); add.disabled = lines.querySelectorAll('.fee-line').length >= 20;
        if (focus) description.querySelector('input').focus();
      }
      lines.append(add); (seed?.items || [{}]).forEach(item => addLine(false,item));
      const student = field('student_id','Student',{options:data.map(row=>[row.id,row.display_name+' · '+row.student_number]),value:String(seed?.student_id || '')});
      const search = field('invoice_search','Find invoice learner',{maxLength:100}); search.querySelector('input').required=false;
      const searchButton = button('Search invoice learners',async()=>{
        if(submit.disabled)return;searchButton.disabled=true;student.querySelector('select').disabled=true;
        try{const selected=student.querySelector('select'), previous=selected.value, label=selected.selectedOptions[0]?.textContent;
          const result=await api('/fees/students?search='+encodeURIComponent(search.querySelector('input').value.trim()));
          selected.replaceChildren(new Option('Choose…',''));
          result.data.forEach(row=>selected.add(new Option(row.display_name+' · '+row.student_number,row.id)));
          if(previous&&!result.data.some(row=>String(row.id)===previous))selected.add(new Option(label,previous));selected.value=previous;
          notify(result.data.length ? 'Learner choices updated. Select the learner before reviewing.' : 'No matching learners. Refine the search.');
        }catch(failure){notify(failure.message);}finally{searchButton.disabled=false;student.querySelector('select').disabled=false;}
      });
      if(seed?.student_id && !data.some(row=>String(row.id)===String(seed.student_id)) && learnerLabel){student.querySelector('select').add(new Option(learnerLabel,seed.student_id,true,true));}
      const edit = button('Edit invoice review',()=>{if(submit.disabled || pendingInvoice())return;snapshot=null;controls.hidden=false;form.querySelector('.df-extension-host')?.removeAttribute('hidden');form.querySelector('[data-invoice-review]')?.remove();submit.textContent='Review invoice';});
      open('Issue fee invoice', [node('p','Choose a learner, enter charges and required additional information, then review before issuing.'),search,searchButton,node('p','Up to 50 matching learners are shown. Refine the search to find another learner.'),student,
        field('issued_on','Issue date',{type:'date',value:seed?.issued_on || today()}),field('due_on','Due date',{type:'date',value:seed?.due_on || ''}),
        field('currency','Currency',{options:['INR','USD','EUR','GBP'].map(code=>[code,code]),value:seed?.currency || default_currency}),lines], async data => {
        if (snapshot) return sendReviewedInvoice(snapshot);
        const terms = reviewTerms(data,lines);
        const body = window.collectDynamicFormData ? await window.collectDynamicFormData('invoice',terms.body) : {...terms.body,custom_forms:{}};
        snapshot = {...terms,body:JSON.parse(JSON.stringify({...body,request_key:crypto.randomUUID()})),token,tenant,learner:student.querySelector('select').selectedOptions[0].textContent,additional:additionalReview()};
        const review = invoiceSummary(snapshot); review.dataset.invoiceReview = ''; review.append(edit);
        controls.after(review); controls.hidden = true; form.querySelector('.df-extension-host')?.setAttribute('hidden',''); submit.textContent = 'Confirm and issue invoice';
        review.scrollIntoView({block:'nearest'}); submit.focus(); return false;
      }, 'Review invoice', seed?.custom_forms || {});
      closeGuard = () => confirm(pendingInvoice() ? 'This save is unconfirmed. The exact request is retained while this page remains open. Close and check the register? Reopen Issue invoice to retry it.' : 'Leave this invoice editor without issuing the invoice?');
    } catch (failure) { notify(failure.message); }
    finally { issue.disabled = false; }
  }

  function recordPayment(invoice) {
    open('Record offline payment', [
      node('p', 'Outstanding: ' + money(invoice.currency, invoice.balance)),
      field('amount', 'Payment amount', { type: 'number', value: invoice.balance }),
      field('paid_on', 'Payment date', { type: 'date', value: today() }),
      field('reference', 'Payment reference', { maxLength: 120 }),
    ], data => post(apiRoot + '/' + invoice.id + '/payments', data), 'Record payment');
  }

  function reversePayment(payment) {
    open('Reverse offline payment', [
      node('p', money(payment.currency, payment.amount) + ' paid on ' + payment.paid_at.slice(0, 10)),
      node('p', 'This reopens the invoice balance and keeps the original payment in its history.'),
      field('reason', 'Reversal reason', { maxLength: 1000 }),
    ], data => post('/fees/payments/' + payment.id + '/reverse', data), 'Confirm payment reversal');
  }

  function viewLedger(studentId = null) {
    const state = field('ledger_status', 'Payment status', { options: [['all', 'All entries'], ['paid', 'Recorded payments'], ['reversed', 'Reversed payments']], value: 'all' });
    const from = field('ledger_from', 'Payment date from', { type: 'date' });
    const to = field('ledger_to', 'Payment date to', { type: 'date' });
    [state, from, to].forEach(wrapper => wrapper.querySelector('input, select').required = false);
    const message = node('p');
    message.setAttribute('role', 'status');
    const entries = node('div');
    entries.className = 'admissions-list payment-ledger-entries';
    let currentPage = 1;
    let requestVersion = 0;
    let applied = new URLSearchParams();
    if (studentId) applied.set('student_id', studentId);
    const exportLedger = button('Export payment ledger CSV', async () => {
      if (!confirm('Export private payment ledger CSV for all matching pages? Applied UTC filters: ' + (applied.toString() || 'all entries') + '. Includes financial and learner details. Share only with authorized recipients. Maximum 10,000 entries and 16 MB.')) return;
      exportLedger.disabled = true;
      try { await privateInvoiceReport('csv',dialogGeneration,applied.toString()); notify('Download requested. Check your browser downloads.'); }
      catch(failure){notify(failure.message);}finally{exportLedger.disabled=false;}
    });
    const prev = button('Previous payments', () => { currentPage--; load(); });
    const nextPage = button('Next payments', () => { currentPage++; load(); });
    const pages = node('div');
    pages.className = 'learning-actions';
    pages.append(prev, nextPage);
    const apply = button('Apply payment filters', () => {
      if (!form.reportValidity()) return;
      applied = new URLSearchParams();
      if (studentId) applied.set('student_id', studentId);
      for (const [key, wrapper] of [['status', state], ['from', from], ['to', to]]) {
        const value = wrapper.querySelector('input, select').value;
        if (value) applied.set(key, value);
      }
      currentPage = 1;
      load();
    });
    async function load() {
      const version = ++requestVersion;
      prev.disabled = nextPage.disabled = true;
      message.textContent = 'Loading payments…';
      entries.replaceChildren();
      try {
        const query = new URLSearchParams(applied);
        query.set('page', currentPage);
        const { data, meta } = await api('/fees/payments?' + query);
        if (version !== requestVersion || !controls.contains(entries) || !dialog.open) return;
        message.textContent = meta.total ? meta.total + (meta.total === 1 ? ' payment entry' : ' payment entries') : 'No payment entries match these filters.';
        for (const payment of data) {
          const row = node('article');
          row.className = 'operations-card';
          row.setAttribute('aria-label', 'Payment entry ' + payment.id);
          row.append(node('strong', payment.invoice_number + ' · ' + money(payment.currency, payment.amount)),
            node('p', payment.display_name + ' · ' + payment.student_number),
            node('p', (payment.status === 'reversed' ? 'Reversed' : 'Recorded') + ' · ' + payment.paid_at.slice(0, 10) + ' · ' + payment.provider),
            node('p', 'Reference: ' + payment.provider_reference));
          if (payment.reversed_at) row.append(node('p', 'Reversed ' + payment.reversed_at + ' UTC · ' + payment.reversal_reason));
          row.append(receiptButton(payment.id));
          entries.append(row);
        }
        prev.disabled = currentPage <= 1;
        nextPage.disabled = currentPage * meta.per_page >= meta.total;
      } catch (failure) {
        if (version === requestVersion && controls.contains(entries)) message.textContent = failure.message;
      }
    }
    open('Payment ledger', [node('p', 'Dates filter original payment dates in UTC. Reversed entries retain their original amounts and do not count as collected payments.'),
      state, from, to, apply, exportLedger, message, entries, pages]);
    for (const wrapper of [state, from, to]) wrapper.addEventListener('keydown', event => {
      if (event.key === 'Enter') { event.preventDefault(); apply.click(); }
    });
    load();
  }

  function receiptButton(id) {
    const download = button('Download receipt PDF', () =>
      downloadAssessmentReport('/fees/payments/' + id + '/receipt', 'RCT-' + String(id).padStart(10, '0') + '.pdf', download));
    download.setAttribute('aria-label', 'Download receipt PDF for payment ' + id);
    return download;
  }

  async function viewInvoice(id) {
    try {
      const { data: invoice, items, payments, reversals = [] } = await api(apiRoot + '/' + id);
      const fields = [
        node('p', invoice.display_name + ' · ' + invoice.student_number),
        node('p', 'Issued ' + invoice.issued_on + ' · Due ' + invoice.due_on),
        node('strong', 'Invoice items'),
      ];
      const lines = node('ul');
      items.forEach(item => lines.append(node('li', item.description + ' · ' + money(invoice.currency, item.amount))));
      fields.push(lines, node('p', 'Total: ' + money(invoice.currency, invoice.total)),
        node('p', 'Paid: ' + money(invoice.currency, invoice.paid)),
        node('strong', 'Outstanding: ' + money(invoice.currency, invoice.balance)));
      if (payments.length) {
        const receipts = node('ul');
        payments.forEach(payment => {
          const receipt = node('li', money(payment.currency, payment.amount) + ' · ' + payment.paid_at.slice(0, 10));
          if (manage && payment.provider === 'manual') {
            const reverse = button('Reverse payment', () => reversePayment(payment));
            reverse.setAttribute('aria-label', 'Reverse payment ' + payment.id);
            receipt.append(reverse);
          }
          receipt.append(receiptButton(payment.id));
          receipts.append(receipt);
        });
        fields.push(node('strong', 'Payment history'), receipts);
      }
      if (reversals.length) {
        const history = node('ul');
        reversals.forEach(reversal => {
          const row = node('li', money(reversal.currency, reversal.amount) + ' · Reversed '
            + reversal.reversed_at.slice(0, 16) + ' UTC · ' + reversal.reason);
          row.append(receiptButton(reversal.payment_id));
          history.append(row);
        });
        fields.push(node('strong', 'Reversed payments'), history);
      }
      if (manage && ['open', 'partial'].includes(invoice.status) && Number(invoice.balance) > 0) {
        fields.push(button('Record offline payment', () => recordPayment(invoice)));
      }
      open(invoice.invoice_number, fields);
    } catch (failure) {
      notify(failure.message);
    }
  }

  async function loadInvoices() {
    const request = ++version;
    status.textContent = 'Loading fee invoices…';
    try {
      const { data, meta } = await api(apiRoot + '?page=' + page);
      if (request !== version) return;
      status.textContent = meta.total ? meta.total + ' invoices' : 'No fee invoices yet.';
      list.replaceChildren();
      for (const invoice of data) {
        const row = node('div');
        row.className = 'admissions-row';
        const label = node('span', invoice.invoice_number);
        label.append(node('small', (manage ? invoice.display_name + ' · ' : '') +
          invoice.status + ' · Outstanding ' + money(invoice.currency, invoice.balance)));
        const view = button('View invoice', () => viewInvoice(invoice.id));
        view.setAttribute('aria-label', 'View invoice ' + invoice.invoice_number);
        row.append(label, view);
        list.append(row);
      }
      previous.disabled = page <= 1;
      next.disabled = page * meta.per_page >= meta.total;
      document.querySelector('#fees-pages').hidden = previous.disabled && next.disabled;
    } catch (failure) {
      if (request === version) status.textContent = failure.message;
    }
  }

  form.querySelector('.close').onclick = () => { if (!submit.disabled && (!closeGuard || closeGuard())) dialog.close(); };
  dialog.addEventListener('cancel', event => { if (submit.disabled || (closeGuard && !closeGuard())) event.preventDefault(); });
  previous.onclick = () => { page--; loadInvoices(); };
  next.onclick = () => { page++; loadInvoices(); };
  issue.onclick = () => createInvoice();
  const exportButton = document.querySelector('#fees-export');
  const exportFormat = document.querySelector('#fees-export-format');
  exportFormat.onchange = () => { exportButton.textContent = 'Export invoices ' + ({ csv: 'CSV', pdf: 'PDF', xlsx: 'Excel' })[exportFormat.value]; };
  async function privateInvoiceReport(format, generation, ledgerQuery = null) {
    const formats = {csv:'text/csv',pdf:'application/pdf',xlsx:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'};
    const active = () => dialog.isConnected && dialog.open && dialogGeneration === generation && localStorage.getItem('eduverse_token') === token && localStorage.getItem('eduverse_tenant') === tenant;
    const response = await fetch(ledgerQuery !== null ? '/api/v1/fees/reports/payments?' + ledgerQuery : '/api/v1/fees/reports/invoices?format=' + format, {credentials:'omit',headers:{Authorization:'Bearer ' + token,'X-Tenant-Slug':tenant},signal:AbortSignal.timeout(60000)});
    if (!response.ok) throw new FormRequestError(await response.json().catch(()=>({})), 'The report could not be prepared.');
    if (!active()) throw new Error('Export cancelled because your account or screen changed.');
    if (response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase() !== formats[format]) throw new Error('The finance report format could not be verified.');
    const max = 16777216; if (Number(response.headers.get('Content-Length')) > max) { await response.body?.cancel(); throw new Error('Report exceeds the 16 MB download limit.'); }
    if (!response.body) throw new Error('The report is empty or incomplete.');
    const reader = response.body.getReader(), chunks = []; let size = 0;
    try { for (;;) {const part = await reader.read(); if(part.done)break;size += part.value.length;if(size > max){await reader.cancel();throw new Error('Report exceeds the 16 MB download limit.');}chunks.push(part.value);} } finally {reader.releaseLock();}
    if (!size) throw new Error('The report is empty or incomplete.');
    const blob = new Blob(chunks,{type:formats[format]}), signature = new Uint8Array(await blob.slice(0,5).arrayBuffer());
    if (format === 'pdf' && String.fromCharCode(...signature) !== '%PDF-' || format === 'xlsx' && !(signature[0]===80&&signature[1]===75&&signature[2]===3&&signature[3]===4)) throw new Error('The report file is incomplete or invalid.');
    if (!active()) throw new Error('Export cancelled because your account or screen changed.');
    const uri = URL.createObjectURL(blob), link = node('a');
    try {link.href=uri;link.download=(ledgerQuery !== null ? 'fee-payments.' : 'fee-invoices.')+format;link.click();}finally{setTimeout(()=>URL.revokeObjectURL(uri),1000);}
  }
  exportButton.onclick = async () => {
    exportButton.disabled = true;
    try {
      const format = exportFormat.value, limit = format === 'pdf' ? 500 : 10000;
      const {meta} = await api(apiRoot + '?page=1'), count = Number(meta?.total);
      if (!Number.isSafeInteger(count) || count < 0) throw new Error('The report count could not be verified. Refresh and retry.');
      if (count === 0) throw new Error('No accessible invoices are available to export.');
      if (count > limit) throw new Error(format === 'pdf' ? 'Too many invoices for PDF. Choose CSV or Excel.' : 'This report exceeds the 10,000-invoice limit. No partial file will be exported.');
      open('Review private invoice report', [node('p','Workspace: '+tenant),node('p','Format: '+({csv:'CSV',pdf:'PDF',xlsx:'Excel'})[format]),node('p',count+' accessible invoices across all register pages.'),node('p','Includes learner and financial information. Share only with authorized recipients. Amounts keep their own currency; no mixed-currency total is calculated.'),node('p','The count is informational. Export uses a fresh consistent server snapshot. '+limit.toLocaleString()+' invoices maximum; downloads up to 16 MB.')], async () => {
        const generation = dialogGeneration;
        await privateInvoiceReport(format,generation);
        controls.replaceChildren(node('p','Download requested. Check your browser downloads.'));submit.hidden=true;return false;
      }, 'Confirm private invoice export');
    } catch (failure) {notify(failure.message);} finally {exportButton.disabled=false;}
  };
  document.querySelector('#fees-ledger').onclick = () => viewLedger();
  document.addEventListener('finance:open-ledger', event => viewLedger(event.detail.studentId));
  document.addEventListener('finance:open-invoice', event => viewInvoice(event.detail.id));
  api('/auth/me').then(({ role }) => {
    manage = ['organization_owner', 'platform_admin', 'accountant'].includes(role);
    if (!manage && role !== 'student') return;
    panel.hidden = false;
    issue.hidden = !manage;
    document.querySelector('a[href="#finance"]').hidden = false;
    loadInvoices();
  }).catch(() => {});
})();
