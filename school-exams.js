(() => {
  if (!token || !tenant) return;
  const panel = document.querySelector('#school-exams');
  const list = document.querySelector('#school-exam-list');
  const ready = api('/auth/me').then(({ role }) => {
    if (!['organization_owner', 'platform_admin', 'teacher', 'student'].includes(role)) return;
    panel.hidden = false;
    document.querySelector('a[href="#school-exams"]').hidden = false;
    return mountCourseQuizzes('/school/exams', list, role !== 'student', {
      school: true,
      async targets() {
        const [school, { data: subjects }] = await Promise.all([api('/school/register'), api('/subjects')]);
        return {
          sections: school.sections.map(section => [section.id, section.class_name + ' · ' + section.name]),
          subjects: subjects.map(subject => [subject.id, subject.name + ' · ' + subject.code]),
          pairs: role === 'teacher' ? school.teaching_pairs : null,
        };
      },
    });
  }).catch(failure => { list.textContent = failure.message; });
  homeActions.exam = async item => {
    const open = await ready;
    if (open) await open(item.id);
  };
})();
