(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#campus');
  const picker = document.querySelector('#campus-resource');
  const create = document.querySelector('#campus-add');
  const list = document.querySelector('#campus-list');
  const status = document.querySelector('#campus-status');
  const previous = document.querySelector('#campus-prev');
  const next = document.querySelector('#campus-next');
  let page = 1;
  let version = 0;
  const title = {
    vehicles: 'Add vehicle', routes: 'Add route', hostels: 'Add hostel', rooms: 'Add hostel room',
    'transport-assignments': 'Assign transport', 'hostel-assignments': 'Assign hostel room',
  };
  const save = (path, data, method = 'POST') => api('/campus/' + path, { method, body: JSON.stringify(data) });
  async function choices(resource, label) {
    const records = [];
    let pageNumber = 1;
    let total;
    do {
      const result = await api('/campus/' + resource + '?page=' + pageNumber++);
      records.push(...result.data);
      total = result.meta.total;
      if (!result.data.length) break;
    } while (records.length < total);
    return records.map(row => [row.id, label(row)]);
  }
  const dates = row => (row.valid_from || row.starts_on) + ' to ' + (row.valid_until || row.ends_on || 'open-ended');
  function describe(kind, row) {
    switch (kind) {
      case 'vehicles': return [row.name, row.vehicle_identifier + ' · ' + row.capacity + ' seats'];
      case 'routes': return [row.name, row.vehicle_name + ' · Position ' + row.position];
      case 'hostels': return [row.name, row.address];
      case 'rooms': return [row.hostel_name + ' · Room ' + row.room_number, row.capacity + ' beds'];
      case 'transport-assignments': return [row.display_name, [row.student_number, row.vehicle_name, row.route_name, row.pickup_point, dates(row)].join(' · ')];
      default: return [row.display_name, [row.student_number, row.hostel_name, 'Room ' + row.room_number, dates(row)].join(' · ')];
    }
  }
  async function render() {
    const kind = picker.value;
    const request = ++version;
    create.textContent = title[kind];
    status.textContent = 'Loading campus records…';
    list.replaceChildren();
    previous.hidden = next.hidden = true;
    try {
      const { data, meta } = await api('/campus/' + kind + '?page=' + page);
      if (version !== request) return;
      if (page > 1 && !data.length) { page--; return render(); }
      status.textContent = data.length ? '' : 'No records to show.';
      next.hidden = page * meta.per_page >= meta.total;
      previous.hidden = page === 1;
      for (const row of data) {
        const card = element('article', '');
        card.className = 'operations-card';
        const [name, description] = describe(kind, row);
        card.append(element('h3', name));
        if (description) card.append(element('p', description));
        if (kind.endsWith('-assignments')) {
          const end = element('button', 'End assignment');
          end.className = 'text-button';
          end.type = 'button';
          end.onclick = () => open('End assignment', [
            element('p', 'Choose the last day ' + row.display_name + ' will use this place.'),
            field('ends_on', 'Final occupied date', 'date'),
          ], 'Save end date', body => save(kind + '/' + row.id + '/end', body, 'PUT'), render);
          card.append(end);
        }
        list.append(card);
      }
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }
  async function editor(kind) {
    if (kind === 'vehicles') return [
      field('name', 'Vehicle name', 'text', { max: 100 }), field('vehicle_identifier', 'Vehicle identifier', 'text', { max: 40 }),
      field('capacity', 'Seats', 'number'),
    ];
    if (kind === 'hostels') return [
      field('name', 'Hostel name', 'text', { max: 100 }), field('address', 'Address (optional)', 'text', { max: 255, optional: true }),
    ];
    if (kind === 'routes') return [
      field('vehicle_id', 'Vehicle', 'select', { choices: await choices('vehicles', row => row.name + ' · ' + row.vehicle_identifier) }),
      field('name', 'Route name', 'text', { max: 100 }), field('position', 'Route position for this vehicle', 'number'),
    ];
    if (kind === 'rooms') return [
      field('hostel_id', 'Hostel', 'select', { choices: await choices('hostels', row => row.name) }),
      field('room_number', 'Room number', 'text', { max: 32 }), field('capacity', 'Beds', 'number'),
    ];
    const transport = kind === 'transport-assignments';
    const [learners, places] = await Promise.all([
      api('/students'), transport ? choices('routes', row => row.vehicle_name + ' · ' + row.name)
        : choices('rooms', row => row.hostel_name + ' · ' + row.room_number),
    ]);
    return [
      field('student_id', 'Learner', 'select', { choices: learners.data.map(row => [row.id, row.display_name + ' · ' + row.student_number]) }),
      field(transport ? 'route_id' : 'room_id', transport ? 'Route' : 'Hostel room', 'select', { choices: places }),
      ...(transport ? [field('pickup_point', 'Pickup point', 'text', { max: 180 })] : []),
      field(transport ? 'valid_from' : 'starts_on', 'Start date', 'date'),
      field(transport ? 'valid_until' : 'ends_on', 'Final occupied date (optional)', 'date', { optional: true }),
    ];
  }
  create.onclick = async () => {
    const kind = picker.value;
    create.disabled = true;
    try {
      const controls = await editor(kind);
      if (picker.value === kind) open(title[kind], controls, 'Save record', data => save(kind, data), async () => {
        page = 1;
        await render();
      });
    } catch (failure) {
      notify(failure.message);
    } finally {
      create.disabled = false;
    }
  };
  picker.onchange = () => { page = 1; return render(); };
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    if (!['organization_owner', 'platform_admin'].includes(role)) return;
    panel.hidden = false;
    document.querySelector('a[href="#campus"]').hidden = false;
    return render();
  }).catch(failure => notify(failure.message));
})();
