/* School CRM — full-featured static demo (GitHub Pages preview).
   Mirrors the PHP + MySQL modules: academics, attendance, exams, fees, CRM,
   surveys, tickets, messages, feedback, reports, audit/backup and role portals. */

const STORAGE_KEY = 'school_crm_demo_v2';
const SEED_VERSION = 2;
const ROLES = ['Admin', 'Teacher', 'Student', 'Parent'];
const STUDENT_STATUS = ['Active', 'Inactive', 'Graduated', 'Transferred'];
const USER_STATUS = ['Active', 'Inactive'];
const GENDERS = ['Male', 'Female', 'Other'];
const ATT_STATUSES = ['present', 'absent', 'late', 'excused'];
const PAYMENT_METHODS = ['Cash', 'Bank transfer', 'Telebirr', 'CBE Birr', 'Card', 'Cheque', 'Other'];
const EXAM_TYPES = ['Quiz', 'Assignment', 'Midterm', 'Final', 'Practical', 'Project'];
const TICKET_PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];
const TICKET_STATUSES = ['open', 'in_progress', 'on_hold', 'resolved'];

function esc(value) {
  return String(value == null ? '' : value).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}
function pad2(n) { return String(n).padStart(2, '0'); }
function toISO(d) { return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()); }
function todayISO() { return toISO(new Date()); }
function addDaysISO(days) { const d = new Date(); d.setDate(d.getDate() + days); return toISO(d); }
function dateNice(iso) {
  if (!iso) return '—';
  const d = new Date(iso.length <= 10 ? iso + 'T00:00:00' : iso);
  if (isNaN(d)) return iso;
  return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}
function dateTimeNice(iso) {
  if (!iso) return '—';
  const d = new Date(iso);
  if (isNaN(d)) return iso;
  return d.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}
function money(n) { return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function pct(num, den) { return den ? Math.round(num / den * 100) : 0; }
function grade(p) { p = Number(p); if (p >= 90) return 'A'; if (p >= 80) return 'B'; if (p >= 70) return 'C'; if (p >= 60) return 'D'; return 'F'; }
function badge(text, color) { return `<span class="badge ${color || ''}">${esc(text)}</span>`; }
function toast(msg) {
  const el = document.getElementById('toast');
  if (!el) return;
  el.textContent = msg;
  el.classList.add('show');
  clearTimeout(toast._t);
  toast._t = setTimeout(() => el.classList.remove('show'), 2800);
}
function nextId(collection) {
  const arr = state[collection] || [];
  return arr.reduce((m, r) => Math.max(m, Number(r.id) || 0), 0) + 1;
}
function arrOptions(arr) { return arr.map(v => ({ value: v, label: v })); }
function classNames() { return state.classes.map(c => c.name); }
function curriculumNames() { return state.curriculums.map(c => c.name); }
function levelNames() { return [...new Set(state.curriculums.flatMap(c => c.levels || []))]; }
function teacherOptions() { return state.teachers.map(t => ({ value: t.id, label: t.name })); }
function studentOptions() { return state.students.map(s => ({ value: s.id, label: s.name })); }

function defaultUpdateState() {
  return {
    installedVersion: '1.0.0',
    latestVersion: '1.1.0',
    releaseTag: 'school-crm-v1.1.0',
    releaseName: 'Report Cards & Update Center',
    publishedAt: addDaysISO(-2),
    checkedAt: null,
    history: [
      { id: 1, version: '1.0.0', fromVersion: '—', installedAt: addDaysISO(-45) + 'T09:00:00', user: 'System', note: 'Initial demo release installed' }
    ]
  };
}
function ensureStateShape(target) {
  const st = target || state;
  if (!st.update || typeof st.update !== 'object') st.update = defaultUpdateState();
  const defaults = defaultUpdateState();
  Object.keys(defaults).forEach(key => {
    if (st.update[key] === undefined || (st.update[key] === null && key !== 'checkedAt')) st.update[key] = defaults[key];
  });
  if (!Array.isArray(st.update.history)) st.update.history = defaults.history;
  if (!Array.isArray(st.notifications)) st.notifications = [];
  if (!Array.isArray(st.bulkEmails)) st.bulkEmails = [];
}
function migrateStateIfNeeded(loaded) {
  if (!loaded || Number(loaded.seedVersion) === SEED_VERSION) return { state: loaded, migrated: false };
  const fresh = seedState();
  if (loaded.update && typeof loaded.update === 'object') fresh.update = loaded.update;
  fresh.role = ROLES.includes(loaded.role) ? loaded.role : 'Admin';
  fresh.tab = typeof loaded.tab === 'string' && loaded.tab ? loaded.tab : 'dashboard';
  ensureStateShape(fresh);
  fresh.audit.unshift({
    id: fresh.audit.reduce((max, entry) => Math.max(max, Number(entry.id) || 0), 0) + 1,
    time: new Date().toISOString(),
    user: 'System',
    role: 'Admin',
    action: 'Demo dataset upgraded',
    detail: `Migrated legacy demo state to the full showcase dataset (${fresh.students.length} students, ${fresh.subjects.length} subjects, ${fresh.exams.length} exams, ${fresh.results.length} results)`
  });
  return { state: fresh, migrated: true };
}

function seedState() {
  const year = '2026/2027';
  const termNames = ['Term 1', 'Term 2', 'Term 3'];
  const today = todayISO();

  /* Deterministic helpers so the sample data is identical on every reset. */
  const hash = (seed) => {
    let x = (Number(seed) ^ 0x9e3779b9) >>> 0;
    x = Math.imul(x ^ (x >>> 16), 0x85ebca6b) >>> 0;
    x = Math.imul(x ^ (x >>> 13), 0xc2b2ae35) >>> 0;
    return ((x ^ (x >>> 16)) >>> 0) / 4294967296;
  };
  const clamp = (value, min, max) => Math.max(min, Math.min(max, value));
  const round1Local = (value) => Math.round(value * 10) / 10;
  const isoAt = (daysAgo, hour, minute) => {
    const d = new Date();
    d.setDate(d.getDate() - daysAgo);
    d.setHours(hour == null ? 9 : hour, minute || 0, 0, 0);
    if (d.getTime() > Date.now() - 60000) d.setTime(Date.now() - 60000 - (minute || 0) * 1000);
    return d.toISOString();
  };
  const usedEmails = new Set(['admin@school.edu', 'selam.b@school.edu', 'dawit.t@school.edu', 'abebe.k@school.edu', 'genet.a@school.edu', 'hanna.t@school.edu', 'yonas.g@school.edu', 'samuel.a@school.edu', 'mariam.b@school.edu', 'daniel.t@school.edu', 'ruth.g@school.edu', 'dawit.h@school.edu', 'mekdes.a@school.edu', 'tsegaye.t@school.edu']);
  const uniqEmail = (first, last) => {
    const base = (first + '.' + last).toLowerCase().replace(/[^a-z0-9.]+/g, '');
    let email = base + '@school.edu';
    let n = 2;
    while (usedEmails.has(email)) { email = base + n + '@school.edu'; n++; }
    usedEmails.add(email);
    return email;
  };

  /* ---------- curriculums, classes & grade levels ---------- */
  const curriculums = [
    { id: 1, name: 'National Curriculum', levels: ['Kindergarten', 'Primary', 'Secondary', 'High School'], description: 'Ethiopian national school curriculum' },
    { id: 2, name: 'STEM Track', levels: ['Grades 9-12'], description: 'Science, Technology, Engineering and Mathematics track' },
    { id: 3, name: 'Social Science', levels: ['Grades 9-12'], description: 'Social science track' }
  ];
  const classes = [];
  for (let grade = 1; grade <= 12; grade++) {
    classes.push({
      id: grade,
      name: 'Grade ' + grade,
      curriculum: 'National Curriculum',
      level: grade <= 6 ? 'Primary' : grade <= 8 ? 'Secondary' : 'High School',
      sections: grade >= 9 ? ['A', 'B', 'C'] : ['A', 'B']
    });
  }
  const gradeNames = classes.map(c => c.name);

  /* ---------- 12 subject teachers (one per subject in every grade) ---------- */
  const teacherSeed = [
    [1, 2, 'Selamawit Bekele', 'selam.b@school.edu', 'BSc Mathematics', 'Mathematics', '+251911000001'],
    [2, 3, 'Dawit Tadesse', 'dawit.t@school.edu', 'BSc Physics', 'Physics', '+251911000002'],
    [3, 11, 'Abebe Kebede', 'abebe.k@school.edu', 'BA English Language & Literature', 'English', '+251911000003'],
    [4, 12, 'Genet Assefa', 'genet.a@school.edu', 'MSc Chemistry', 'Chemistry', '+251911000004'],
    [5, 15, 'Tigist Haile', 'tigist.h@school.edu', 'BSc Biology', 'Biology', '+251911000005'],
    [6, 16, 'Yohannes Mekonnen', 'yohannes.m@school.edu', 'BSc Computer Science', 'Information Technology', '+251911000006'],
    [7, 17, 'Hiwot Alemayehu', 'hiwot.a@school.edu', 'BA Political Science & Civics', 'Civic Education', '+251911000007'],
    [8, 18, 'Bekele Desta', 'bekele.d@school.edu', 'BSc Geography & Environmental Studies', 'Geography', '+251911000008'],
    [9, 19, 'Marta Gebre', 'marta.g@school.edu', 'BA History', 'History', '+251911000009'],
    [10, 20, 'Tesfaye Lemma', 'tesfaye.l@school.edu', 'BA Amharic Language & Literature', 'Amharic', '+251911000010'],
    [11, 21, 'Kalkidan Tesema', 'kalkidan.t@school.edu', 'BSc Sport Science', 'Physical Education', '+251911000011'],
    [12, 22, 'Nahom Asrat', 'nahom.a@school.edu', 'MBA', 'Business', '+251911000012']
  ];
  const teachers = teacherSeed.map(([id, userId, name, email, qualification, subject, phone]) => ({ id, userId, name, email, qualification, subject, phone, status: 'Active' }));

  /* ---------- all 12 subjects for every grade level ---------- */
  const subjectSeed = [
    [1, 'Mathematics', 'MATH', 'Mathematics, algebra, geometry and statistics'],
    [2, 'Physics', 'PHY', 'Physics and experimental science'],
    [3, 'English', 'ENG', 'English language and literature'],
    [4, 'Chemistry', 'CHEM', 'Chemistry and laboratory practice'],
    [5, 'Biology', 'BIO', 'Biology and life sciences'],
    [6, 'Information Technology', 'IT', 'Computer and IT skills'],
    [7, 'Civic Education', 'CIV', 'Civics and ethical education'],
    [8, 'Geography', 'GEO', 'Geography and environmental studies'],
    [9, 'History', 'HIS', 'History and heritage'],
    [10, 'Amharic', 'AMH', 'Amharic language and literature'],
    [11, 'Physical Education', 'PE', 'Physical education and sport'],
    [12, 'Business', 'BUS', 'Business and entrepreneurship']
  ];
  const subjects = subjectSeed.map(([id, name, code, description]) => ({ id, name, code, description, classes: gradeNames.slice(), teacherId: id }));

  /* ---------- 60 students: 5 per Grade 1-12, sections populated ---------- */
  const students = [
    { id: 1, userId: 4, name: 'Hanna Tesfaye', email: 'hanna.t@school.edu', className: 'Grade 11', section: 'A', enrollmentNo: 'ENR-011', status: 'Active', gender: 'Female', dob: '2009-05-12', address: 'Addis Ababa' },
    { id: 2, userId: 5, name: 'Yonas Girma', email: 'yonas.g@school.edu', className: 'Grade 10', section: 'B', enrollmentNo: 'ENR-010', status: 'Active', gender: 'Male', dob: '2010-02-20', address: 'Addis Ababa' },
    { id: 3, userId: 7, name: 'Samuel Alemu', email: 'samuel.a@school.edu', className: 'Grade 9', section: 'A', enrollmentNo: 'ENR-009', status: 'Active', gender: 'Male', dob: '2011-08-03', address: 'Addis Ababa' },
    { id: 4, userId: 9, name: 'Mariam Bekele', email: 'mariam.b@school.edu', className: 'Grade 9', section: 'B', enrollmentNo: 'ENR-012', status: 'Active', gender: 'Female', dob: '2011-01-15', address: 'Addis Ababa' },
    { id: 5, userId: 10, name: 'Daniel Tesfaye', email: 'daniel.t@school.edu', className: 'Grade 12', section: 'A', enrollmentNo: 'ENR-005', status: 'Active', gender: 'Male', dob: '2008-11-09', address: 'Addis Ababa' },
    { id: 6, userId: 13, name: 'Ruth Girma', email: 'ruth.g@school.edu', className: 'Grade 10', section: 'A', enrollmentNo: 'ENR-014', status: 'Active', gender: 'Female', dob: '2010-04-28', address: 'Addis Ababa' },
    { id: 7, userId: 14, name: 'Dawit Haile', email: 'dawit.h@school.edu', className: 'Grade 12', section: 'B', enrollmentNo: 'ENR-007', status: 'Inactive', gender: 'Male', dob: '2008-06-11', address: 'Addis Ababa' }
  ];
  const extraStudentNames = [
    ['Abel', 'Tadesse', 'Male'], ['Bethel', 'Mekonnen', 'Female'], ['Nahom', 'Girma', 'Male'], ['Eden', 'Tesfaye', 'Female'], ['Yared', 'Bekele', 'Male'],
    ['Selam', 'Haile', 'Female'], ['Kidus', 'Alemayehu', 'Male'], ['Rahel', 'Desta', 'Female'], ['Bereket', 'Assefa', 'Male'], ['Meklit', 'Tadesse', 'Female'],
    ['Robel', 'Getachew', 'Male'], ['Hana', 'Yohannes', 'Female'], ['Fikru', 'Desta', 'Male'], ['Genet', 'Alemayehu', 'Female'], ['Solomon', 'Haile', 'Male'],
    ['Mahlet', 'Assefa', 'Female'], ['Eyob', 'Mekonnen', 'Male'], ['Sara', 'Bekele', 'Female'], ['Mikias', 'Tadesse', 'Male'], ['Bethlehem', 'Girma', 'Female'],
    ['Henok', 'Tesfaye', 'Male'], ['Tsion', 'Haile', 'Female'], ['Amare', 'Getachew', 'Male'], ['Lidya', 'Assefa', 'Female'], ['Dawit', 'Mekonnen', 'Male'],
    ['Ruth', 'Alemayehu', 'Female'], ['Samrawit', 'Girma', 'Female'], ['Biniyam', 'Tesfaye', 'Male'], ['Kalkidan', 'Haile', 'Female'], ['Natnael', 'Bekele', 'Male'],
    ['Zewditu', 'Assefa', 'Female'], ['Amanuel', 'Tadesse', 'Male'], ['Feven', 'Yohannes', 'Female'], ['Tewodros', 'Desta', 'Male'], ['Meseret', 'Getachew', 'Female'],
    ['Getachew', 'Bekele', 'Male'], ['Meron', 'Tesfaye', 'Female'], ['Siyoum', 'Haile', 'Male'], ['Genet', 'Mekonnen', 'Female'], ['Yonas', 'Assefa', 'Male'],
    ['Alem', 'Tadesse', 'Male'], ['Bruktawit', 'Girma', 'Female'], ['Girma', 'Bekele', 'Male'], ['Tigist', 'Alemayehu', 'Female'], ['Abenezer', 'Desta', 'Male'],
    ['Wubet', 'Mekonnen', 'Female'], ['Mulugeta', 'Haile', 'Male'], ['Eyerusalem', 'Tesfaye', 'Female'], ['Dagmawi', 'Assefa', 'Male'], ['Lemlem', 'Tadesse', 'Female'],
    ['Hailemariam', 'Yohannes', 'Male'], ['Selam', 'Desta', 'Female'], ['Adugna', 'Mekonnen', 'Male']
  ];
  const sectionTargets = (grade) => grade >= 9 ? { A: 2, B: 2, C: 1 } : (grade % 2 === 1 ? { A: 3, B: 2 } : { A: 2, B: 3 });
  const addresses = ['Bole, Addis Ababa', 'Yeka, Addis Ababa', 'Kirkos, Addis Ababa', 'Nifas Silk-Lafto, Addis Ababa', 'Gullele, Addis Ababa', 'Arada, Addis Ababa', 'Lideta, Addis Ababa', 'Akaki Kaliti, Addis Ababa'];
  const usedEnrollment = new Set(students.map(s => s.enrollmentNo));
  let nextStudentId = 8, nextStudentUserId = 23, nextEnrollment = 15, extraIdx = 0;
  for (let grade = 1; grade <= 12; grade++) {
    const className = 'Grade ' + grade;
    const targets = sectionTargets(grade);
    ['A', 'B', 'C'].forEach(section => {
      if (!targets[section]) return;
      let count = students.filter(s => s.className === className && s.section === section).length;
      while (count < targets[section]) {
        const [first, last, gender] = extraStudentNames[extraIdx++];
        let enrollmentNo;
        do { enrollmentNo = 'ENR-' + String(nextEnrollment++).padStart(3, '0'); } while (usedEnrollment.has(enrollmentNo));
        usedEnrollment.add(enrollmentNo);
        const id = nextStudentId++;
        const userId = nextStudentUserId++;
        const dobYear = 2020 - grade;
        const dob = dobYear + '-' + pad2(((id * 5) % 12) + 1) + '-' + pad2(((id * 7) % 27) + 1);
        students.push({ id, userId, name: first + ' ' + last, email: uniqEmail(first, last), className, section, enrollmentNo, status: 'Active', gender, dob, address: addresses[id % addresses.length] });
        count++;
      }
    });
  }

  /* ---------- 34 parents; every student linked; Mekdes has 3 children ---------- */
  const gradeFiveChild = students.find(s => s.className === 'Grade 5' && s.section === 'A');
  const parents = [
    { id: 1, userId: 6, name: 'Mekdes Alemu', email: 'mekdes.a@school.edu', phone: '+251911000010', occupation: 'Teacher', children: [2, 3, gradeFiveChild.id] },
    { id: 2, userId: 8, name: 'Tsegaye Tesfaye', email: 'tsegaye.t@school.edu', phone: '+251911000011', occupation: 'Accountant', children: [1, 5] }
  ];
  const parentSeed = [
    ['Tigist', 'Alemu', 'Accountant'], ['Tesfaye', 'Bekele', 'Civil Engineer'], ['Almaz', 'Girma', 'Nurse'], ['Solomon', 'Tadesse', 'Shop Owner'],
    ['Rahel', 'Mekonnen', 'Bank Officer'], ['Getachew', 'Assefa', 'Agri-business Owner'], ['Hana', 'Desta', 'Teacher'], ['Yohannes', 'Haile', 'Driver'],
    ['Meseret', 'Lemma', 'Tailor'], ['Abebe', 'Worku', 'Police Officer'], ['Selamawit', 'Girma', 'Pharmacist'], ['Dawit', 'Alemu', 'Software Developer'],
    ['Marta', 'Tesfaye', 'Lecturer'], ['Bekele', 'Tadesse', 'Electrician'], ['Genet', 'Haile', 'Shop Assistant'], ['Fikru', 'Assefa', 'Mechanic'],
    ['Kidist', 'Mekonnen', 'Accountant'], ['Nahom', 'Desta', 'Architect'], ['Meron', 'Bekele', 'Journalist'], ['Bereket', 'Girma', 'Business Owner'],
    ['Sara', 'Tadesse', 'Doctor'], ['Tewodros', 'Alemayehu', 'Bank Manager'], ['Bethlehem', 'Assefa', 'Social Worker'], ['Yared', 'Haile', 'Carpenter'],
    ['Tsion', 'Mekonnen', 'Teacher'], ['Amare', 'Desta', 'Driver'], ['Lidya', 'Bekele', 'Designer'], ['Henok', 'Tadesse', 'Engineer'],
    ['Eden', 'Girma', 'Nurse'], ['Mikias', 'Alemayehu', 'Trader'], ['Mahlet', 'Assefa', 'Librarian'], ['Eyob', 'Haile', 'IT Support']
  ];
  const linkedChildren = new Set(parents.flatMap(p => p.children));
  const unlinkedStudents = students.filter(s => !linkedChildren.has(s.id));
  const surnameOf = (name) => String(name || '').trim().split(/\s+/).pop();
  const assignedChildren = new Set();
  const parentChildIds = new Map();
  parentSeed.forEach(([first, last], index) => {
    const take = index < 23 ? 2 : 1;
    const kids = [];
    unlinkedStudents.forEach(st => {
      if (kids.length >= take || assignedChildren.has(st.id)) return;
      if (surnameOf(st.name) === last) { kids.push(st.id); assignedChildren.add(st.id); }
    });
    parentChildIds.set(index, kids);
  });
  const leftoverStudents = unlinkedStudents.filter(s => !assignedChildren.has(s.id));
  let leftoverCursor = 0;
  parentSeed.forEach(([first, last], index) => {
    const take = index < 23 ? 2 : 1;
    const kids = parentChildIds.get(index);
    while (kids.length < take && leftoverCursor < leftoverStudents.length) {
      const st = leftoverStudents[leftoverCursor++];
      if (assignedChildren.has(st.id)) continue;
      kids.push(st.id); assignedChildren.add(st.id);
    }
  });
  parentSeed.forEach(([first, last, occupation], index) => {
    const id = 3 + index;
    const userId = 76 + index;
    parents.push({ id, userId, name: first + ' ' + last, email: uniqEmail(first, last), phone: '+2519110000' + String(20 + index), occupation, children: parentChildIds.get(index) });
  });

  /* ---------- user accounts for every profile ---------- */
  const users = [
    { id: 1, name: 'Adugna Gizaw', email: 'admin@school.edu', role: 'Admin', status: 'Active', dept: 'Administration' },
    ...teachers.map(t => ({ id: t.userId, name: t.name, email: t.email, role: 'Teacher', status: t.status, dept: t.subject })),
    ...students.map(s => ({ id: s.userId, name: s.name, email: s.email, role: 'Student', status: s.status, dept: s.className + '-' + s.section })),
    ...parents.map(p => ({ id: p.userId, name: p.name, email: p.email, role: 'Parent', status: 'Active', dept: 'Guardian' }))
  ].sort((a, b) => a.id - b.id);
  const userLookup = new Map(users.map(u => [u.id, u]));
  const studentLookup = new Map(students.map(s => [s.id, s]));

  /* ---------- attendance: 40 recent school days per student ---------- */
  const attendance = [];
  const schoolDays = [];
  let dayCursor = new Date();
  while (schoolDays.length < 40) {
    const dow = dayCursor.getDay();
    if (dow !== 0 && dow !== 6) schoolDays.push(toISO(dayCursor));
    dayCursor.setDate(dayCursor.getDate() - 1);
  }
  if (!schoolDays.includes(today)) schoolDays.push(today);
  schoolDays.sort();
  const absentRemarks = ['Medical appointment', 'Family emergency', 'Unwell — stayed home', 'Travelling with family', 'Medical follow-up'];
  const lateRemarks = ['Arrived late — transport delay', 'Late after morning appointment', 'Late — traffic on the ring road'];
  const excusedRemarks = ['School-approved sports event', 'Excused for family ceremony', 'Excused for dental appointment', 'Excused for religious holiday'];
  let attendanceId = 1;
  students.forEach(st => {
    const highRisk = st.id % 19 === 0;
    const midRisk = st.id % 7 === 0 && !highRisk;
    const absentBar = highRisk ? 26 : midRisk ? 8 : 4 + (st.id % 3);
    const lateBar = absentBar + (highRisk ? 7 : 5 + (st.id % 2));
    const excusedBar = lateBar + (highRisk ? 5 : 3);
    schoolDays.forEach((date, dayIdx) => {
      const roll = hash(st.id * 1009 + dayIdx * 37 + 11) * 100;
      let status = 'present';
      if (roll >= 100 - absentBar) status = 'absent';
      else if (roll >= 100 - lateBar) status = 'late';
      else if (roll >= 100 - excusedBar) status = 'excused';
      let remarks = '';
      if (status === 'absent') remarks = absentRemarks[(st.id + dayIdx) % absentRemarks.length];
      else if (status === 'late') remarks = lateRemarks[(st.id + dayIdx) % lateRemarks.length];
      else if (status === 'excused') remarks = excusedRemarks[(st.id + dayIdx) % excusedRemarks.length];
      attendance.push({ id: attendanceId++, studentId: st.id, className: st.className, section: st.section, date, status, remarks });
    });
  });

  /* ---------- 3 terms of exams and marks for every subject of every student ---------- */
  const exams = [];
  const results = [];
  const term2Types = ['Quiz', 'Assignment', 'Project', 'Practical'];
  const remarkBands = [
    ['Outstanding — consistently excellent', 'Excellent work; a pleasure to teach', 'Mastery shown across all topics'],
    ['Very good work; keep it up', 'Strong performance with minor gaps', 'Good understanding and application'],
    ['Good effort; keep practising', 'Satisfactory progress; can improve further', 'Solid work; revise key topics'],
    ['Satisfactory; needs more practice', 'Basic understanding; extra practice advised', 'Improving but needs consistency'],
    ['Below expectation; needs support', 'Extra support and practice required', 'Struggling with core concepts'],
    ['Needs urgent support and regular practice', 'Significant gaps; remedial support advised', 'Must attend catch-up sessions']
  ];
  const markOverrides = {
    '1:2:0': { marks: 44, remarks: 'Excellent' },
    '2:1:0': { marks: 84, remarks: 'Good progress' },
    '6:1:0': { marks: 72, remarks: 'Needs more practice' },
    '3:3:0': { marks: 65, remarks: 'Improve writing' },
    '3:1:0': { marks: 18, remarks: 'Excellent work on the assignment' },
    '5:2:2': { marks: 78, remarks: 'Solid final result' }
  };
  const trendFor = (id) => (id % 7 - 3) * 1.6 + (id % 8 === 0 ? 4 : 0);
  const abilityFor = (id) => id % 9 === 0 ? 90 : id % 11 === 0 ? 54 : 62 + ((id * 17) % 29);
  const examDateOffsets = {
    'Term 1': (grade, subjectId) => -58 + ((grade + subjectId) % 9),
    'Term 2': (grade, subjectId) => -12 + ((grade * 2 + subjectId) % 19),
    'Term 3': (grade, subjectId) => 24 + ((grade + subjectId * 2) % 16)
  };
  let examId = 1, resultId = 1;
  classes.forEach(cls => {
    const gradeNo = Number(cls.name.replace('Grade ', ''));
    const classStudents = students.filter(s => s.className === cls.name);
    termNames.forEach((term, tIdx) => {
      subjects.forEach(sub => {
        let type = 'Midterm', name = 'Midterm ' + sub.name, maxMarks = 100;
        if (tIdx === 0) {
          type = 'Midterm'; name = 'Midterm ' + sub.name; maxMarks = 100;
          if (gradeNo === 9 && sub.id === 1) { type = 'Assignment'; name = 'Mathematics Assignment 1'; maxMarks = 20; }
          if (gradeNo === 9 && sub.id === 3) { type = 'Midterm'; name = 'English Midterm'; maxMarks = 100; }
          if (gradeNo === 11 && sub.id === 2) { type = 'Quiz'; name = 'Physics Quiz 1'; maxMarks = 50; }
        } else if (tIdx === 1) {
          type = term2Types[(sub.id - 1) % term2Types.length];
          name = sub.name + ' ' + type;
          maxMarks = type === 'Quiz' || type === 'Practical' ? 50 : 100;
        } else {
          type = 'Final'; name = 'Final ' + sub.name; maxMarks = 100;
        }
        const date = addDaysISO(examDateOffsets[term](gradeNo, sub.id));
        const exam = { id: examId++, name, type, className: cls.name, section: '', subjectId: sub.id, date, maxMarks, term, year };
        exams.push(exam);
        classStudents.forEach(st => {
          const override = markOverrides[st.id + ':' + sub.id + ':' + tIdx];
          let marks, remarks;
          if (override) {
            marks = clamp(override.marks, 0, maxMarks);
            remarks = override.remarks;
          } else {
            const ability = abilityFor(st.id);
            const subjectAdj = ((st.id * 7 + sub.id * 13) % 19) - 9;
            const noise = Math.round((hash(st.id * 1009 + sub.id * 97 + tIdx * 31) - 0.5) * 10);
            const pctRaw = clamp(ability + subjectAdj + trendFor(st.id) * tIdx + noise, 28, 99);
            marks = clamp(Math.round(pctRaw / 100 * maxMarks), 0, maxMarks);
            const bandIndex = pctRaw >= 90 ? 0 : pctRaw >= 80 ? 1 : pctRaw >= 70 ? 2 : pctRaw >= 60 ? 3 : pctRaw >= 50 ? 4 : 5;
            const band = remarkBands[bandIndex];
            remarks = band[Math.floor(hash(st.id * 131 + sub.id * 17 + tIdx * 7) * band.length) % band.length];
          }
          const pct = round1Local(marks / maxMarks * 100);
          results.push({ id: resultId++, examId: exam.id, studentId: st.id, marks, grade: grade(pct), remarks });
        });
      });
    });
  });

  /* ---------- fee structures for every class and realistic payments ---------- */
  const feeStructures = [];
  const classFeeInfo = {};
  let feeId = 1;
  classes.forEach(cls => {
    const gradeNo = Number(cls.name.replace('Grade ', ''));
    const tuition = 3000 + gradeNo * 300;
    const registration = 2000;
    const lab = gradeNo <= 8 ? 500 + gradeNo * 25 : 800 + gradeNo * 35;
    const rows = [
      { name: 'Registration', amount: registration, term: 'Term 1', dueDate: addDaysISO(-25) },
      { name: 'Tuition', amount: tuition, term: 'Term 1', dueDate: addDaysISO(20) },
      { name: 'Tuition', amount: tuition, term: 'Term 2', dueDate: addDaysISO(120) },
      { name: 'Tuition', amount: tuition, term: 'Term 3', dueDate: addDaysISO(220) },
      { name: 'Lab Fee', amount: lab, term: 'Term 1', dueDate: addDaysISO(30) }
    ];
    const created = rows.map(row => ({ id: feeId++, className: cls.name, name: row.name, amount: row.amount, term: row.term, year, dueDate: row.dueDate }));
    feeStructures.push(...created);
    classFeeInfo[cls.name] = { total: created.reduce((sum, f) => sum + f.amount, 0), fees: created };
  });
  const payments = [];
  const refPrefix = { 'Bank transfer': 'BK-', 'Telebirr': 'TB-', 'CBE Birr': 'CB-', 'Card': 'CD-', 'Cheque': 'CH-' };
  let paymentId = 1;
  students.forEach(st => {
    const info = classFeeInfo[st.className];
    const profile = st.id % 10;
    let ratio;
    if (st.id % 17 === 0) ratio = 0;
    else if (profile <= 2) ratio = 1;
    else if (profile <= 4) ratio = 0.85 + (st.id % 3) * 0.05;
    else if (profile <= 6) ratio = 0.6 + (st.id % 4) * 0.05;
    else if (profile <= 8) ratio = 0.3 + (st.id % 3) * 0.08;
    else ratio = 0.1 + (st.id % 2) * 0.08;
    const targetPaid = ratio >= 0.999 ? info.total : Math.round(info.total * ratio / 50) * 50;
    if (targetPaid <= 0) return;
    const count = targetPaid === info.total ? 2 : ratio >= 0.7 ? 2 : 1;
    const linkedFees = [info.fees[1], info.fees[0], info.fees[4]];
    let remaining = targetPaid;
    for (let i = 0; i < count; i++) {
      let amount;
      if (count === 1) amount = remaining;
      else if (i === 0) amount = Math.min(remaining, Math.round(targetPaid * 0.65 / 50) * 50);
      else amount = remaining;
      if (amount <= 0) continue;
      remaining -= amount;
      const method = PAYMENT_METHODS[(st.id + i * 3) % PAYMENT_METHODS.length];
      const id = paymentId++;
      payments.push({
        id, studentId: st.id, feeId: linkedFees[i % linkedFees.length].id, amount,
        date: addDaysISO(-(8 + ((st.id * 3 + i * 11) % 30))), year, method,
        reference: refPrefix[method] ? refPrefix[method] + String(1000 + id * 7 + (st.id % 90)) : '',
        receipt: 'RCPT-' + (1000 + id),
        notes: count === 2 ? (i === 0 ? 'First installment' : (remaining === 0 && targetPaid === info.total ? 'Paid in full' : 'Second installment')) : (targetPaid === info.total ? 'Paid in full' : 'Part payment')
      });
    }
  });

  /* ---------- events: past and upcoming ---------- */
  const events = [
    { id: 1, title: 'Parent-Teacher Conference', startDate: addDaysISO(2), endDate: addDaysISO(2), description: 'Term 1 parent-teacher meetings for all classes in the main hall.' },
    { id: 2, title: 'Science Fair', startDate: addDaysISO(7), endDate: addDaysISO(7), description: 'Student projects and demonstrations from Grade 5 to Grade 12.' },
    { id: 3, title: 'Midterm Exams Begin', startDate: addDaysISO(14), endDate: addDaysISO(18), description: 'Midterm examination week for all grade levels.' },
    { id: 4, title: 'Sports Day', startDate: addDaysISO(-5), endDate: addDaysISO(-5), description: 'Inter-house athletics competition at the school stadium.' },
    { id: 5, title: 'Staff Meeting', startDate: addDaysISO(1), endDate: addDaysISO(1), description: 'Weekly staff planning meeting in the staff room.' },
    { id: 6, title: 'New Student Orientation', startDate: addDaysISO(-20), endDate: addDaysISO(-20), description: 'Welcome and orientation for new students and their families.' },
    { id: 7, title: 'Founders Day', startDate: addDaysISO(-30), endDate: addDaysISO(-30), description: 'School anniversary celebration with performances and awards.' },
    { id: 8, title: 'Health & Nutrition Talk', startDate: addDaysISO(5), endDate: addDaysISO(5), description: 'School nurse and guest nutritionist speak to Grade 4-8 students.' },
    { id: 9, title: 'Curriculum Review Meeting', startDate: addDaysISO(9), endDate: addDaysISO(9), description: 'Department heads review Term 1 coverage and Term 2 plans.' },
    { id: 10, title: 'Art & Culture Day', startDate: addDaysISO(10), endDate: addDaysISO(10), description: 'Student art exhibition, poetry and cultural performances.' },
    { id: 11, title: 'Library Week', startDate: addDaysISO(18), endDate: addDaysISO(22), description: 'Reading challenges, book displays and author visits.' },
    { id: 12, title: 'Robotics Workshop', startDate: addDaysISO(21), endDate: addDaysISO(21), description: 'Hands-on robotics session for Grade 7-12 IT students.' },
    { id: 13, title: 'Grade 12 Career Fair', startDate: addDaysISO(25), endDate: addDaysISO(25), description: 'University representatives and professionals meet Grade 12 students.' },
    { id: 14, title: 'Term 1 Awards Ceremony', startDate: addDaysISO(28), endDate: addDaysISO(28), description: 'Recognition of academic, sports and community achievements.' },
    { id: 15, title: 'Inter-School Football', startDate: addDaysISO(30), endDate: addDaysISO(30), description: 'Home fixture against St. Mary Secondary School.' },
    { id: 16, title: 'Music & Choir Concert', startDate: addDaysISO(35), endDate: addDaysISO(35), description: 'Evening concert by the school choir and music club.' },
    { id: 17, title: 'Library Book Drive', startDate: addDaysISO(-12), endDate: addDaysISO(-10), description: 'Book collection drive for the school library.' },
    { id: 18, title: 'Parent Association Meeting', startDate: addDaysISO(-3), endDate: addDaysISO(-3), description: 'Monthly parent association planning meeting.' }
  ];

  /* ---------- announcements: public and role-targeted ---------- */
  const announcements = [
    { id: 1, title: 'Midterm Exam Timetable Published', audience: 'All', date: addDaysISO(-1), body: 'Students and parents can review the updated exam timetable and rooms from the dashboard.' },
    { id: 2, title: 'Teacher Gradebook Submission Reminder', audience: 'Teacher', date: addDaysISO(-2), body: 'Please finalize Term 1 continuous assessment scores by Friday 5:00 PM.' },
    { id: 3, title: 'Fee Payment Deadline', audience: 'Parent', date: today, body: 'Term 1 fees are due within 20 days. Payments can be recorded at the school office or via Telebirr.' },
    { id: 4, title: 'Science Fair Volunteers Wanted', audience: 'Student', date: addDaysISO(-3), body: 'Sign up with your science teacher to present a project at the Science Fair.' },
    { id: 5, title: 'Report Cards Available Online', audience: 'All', date: today, body: 'Term 1 report cards are now available under Report Cards for all parents and students.' },
    { id: 6, title: 'Parent-Teacher Conference Schedule', audience: 'Parent', date: addDaysISO(-1), body: 'Conference slots open in two days. Please confirm your preferred time with the class teacher.' },
    { id: 7, title: 'Examination Conduct Guidelines', audience: 'Student', date: addDaysISO(-2), body: 'Review the exam rules: arrive 15 minutes early, bring your own stationery and student ID.' },
    { id: 8, title: 'Staff Development Workshop', audience: 'Teacher', date: addDaysISO(-5), body: 'A workshop on continuous assessment and report-card writing will be held next week.' },
    { id: 9, title: 'System Maintenance Window', audience: 'All', date: addDaysISO(-4), body: 'The school portal will be under maintenance on Sunday from 1:00 AM to 3:00 AM.' },
    { id: 10, title: 'New Library Books', audience: 'All', date: addDaysISO(-7), body: 'The library has added 320 new titles across science, literature and reference collections.' },
    { id: 11, title: 'Bursary Applications Open', audience: 'Parent', date: addDaysISO(-6), body: 'Partial bursaries for Term 2 are open to qualifying families. Contact the accounts office.' },
    { id: 12, title: 'Term 1 Sports Fixtures', audience: 'Student', date: addDaysISO(-8), body: 'Football and athletics fixtures are posted on the sports noticeboard and events calendar.' },
    { id: 13, title: 'Admin Office Hours Update', audience: 'Admin', date: addDaysISO(-3), body: 'The administration office will close at 4:00 PM on Friday for the monthly records audit.' },
    { id: 14, title: 'Survey Participation Reminder', audience: 'All', date: addDaysISO(-2), body: 'Please take a few minutes to complete the active surveys listed under Surveys in your portal.' }
  ];

  /* ---------- messages between staff, students and parents ---------- */
  const messages = [
    { id: 1, fromId: 2, toId: 1, subject: 'Term 1 grade submission reminder', body: 'Please remind teachers to submit Term 1 marks.', date: isoAt(1, 9, 0), read: false },
    { id: 2, fromId: 1, toId: 2, subject: 'Please update Grade 10 marks', body: 'Grade 10 mathematics marks are still missing.', date: isoAt(2, 14, 30), read: true },
    { id: 3, fromId: 2, toId: 4, subject: 'Great improvement in mathematics', body: 'Keep up the good work in mathematics this term.', date: isoAt(3, 11, 15), read: false },
    { id: 4, fromId: 1, toId: 6, subject: 'Fee payment receipt', body: 'Your fee payment has been recorded. Thank you.', date: isoAt(4, 16, 0), read: false },
    { id: 5, fromId: 6, toId: 1, subject: 'Question about parent portal', body: 'How can I see my child\'s attendance history?', date: isoAt(5, 8, 20), read: true },
    { id: 6, fromId: 5, toId: 2, subject: 'Physics quiz question', body: 'Could you explain the last question on the quiz?', date: isoAt(1, 10, 10), read: false },
    { id: 7, fromId: 1, toId: 3, subject: 'Physics lab equipment', body: 'New optics kits have arrived for the Grade 11 and Grade 12 physics labs.', date: isoAt(2, 9, 45), read: false },
    { id: 8, fromId: 3, toId: 1, subject: 'Re: Physics lab equipment', body: 'Thank you — I will schedule the practical sessions for next week.', date: isoAt(1, 13, 10), read: true },
    { id: 9, fromId: 1, toId: 4, subject: 'Report card available', body: 'Your Term 1 report card is ready under Report Cards. Please review it with your parents.', date: isoAt(0, 8, 30), read: false },
    { id: 10, fromId: 4, toId: 2, subject: 'Extra mathematics practice', body: 'Could you recommend additional exercises for algebra and geometry?', date: isoAt(2, 15, 20), read: false },
    { id: 11, fromId: 2, toId: 4, subject: 'Re: Extra mathematics practice', body: 'Yes — I have shared a practice sheet with the class representative. Focus on questions 4-12.', date: isoAt(2, 17, 5), read: true },
    { id: 12, fromId: 6, toId: 2, subject: 'Samuel and Yonas progress', body: 'Could we schedule a short call to discuss Samuel and Yonas progress in mathematics?', date: isoAt(1, 11, 40), read: false },
    { id: 13, fromId: 2, toId: 6, subject: 'Re: Samuel and Yonas progress', body: 'Of course. I am available after 3:30 PM on Thursday — let me know what suits you.', date: isoAt(1, 12, 15), read: false },
    { id: 14, fromId: 1, toId: 8, subject: 'Parent-Teacher Conference', body: 'Thank you for confirming your attendance for Hanna and Daniel.', date: isoAt(3, 10, 5), read: true },
    { id: 15, fromId: 8, toId: 1, subject: 'Re: Parent-Teacher Conference', body: 'Happy to attend. Is there anything we should prepare in advance?', date: isoAt(2, 8, 50), read: false },
    { id: 16, fromId: 1, toId: 11, subject: 'English department meeting', body: 'Department meeting on Thursday at 1:00 PM to review Term 1 writing assessments.', date: isoAt(3, 15, 0), read: false },
    { id: 17, fromId: 11, toId: 1, subject: 'Re: English department meeting', body: 'Noted, I will bring the moderated samples and the reading list.', date: isoAt(2, 16, 10), read: true },
    { id: 18, fromId: 1, toId: 15, subject: 'Biology lab stock', body: 'Please submit the Term 2 consumables list for the biology laboratory.', date: isoAt(4, 9, 0), read: false },
    { id: 19, fromId: 15, toId: 1, subject: 'Re: Biology lab stock', body: 'I will send the list by Friday morning.', date: isoAt(3, 10, 45), read: true },
    { id: 20, fromId: 1, toId: 16, subject: 'IT lab maintenance', body: 'The IT lab will be upgraded this weekend; please back up student project files.', date: isoAt(3, 9, 30), read: false },
    { id: 21, fromId: 16, toId: 1, subject: 'Re: IT lab maintenance', body: 'Backups are complete and the new machines are ready for installation.', date: isoAt(2, 11, 20), read: true },
    { id: 22, fromId: 1, toId: 6, subject: 'Term 1 report cards', body: 'Your children\'s Term 1 report cards are now available online.', date: isoAt(0, 9, 5), read: false },
    { id: 23, fromId: 6, toId: 1, subject: 'Re: Term 1 report cards', body: 'Thank you — we will review them this evening.', date: isoAt(0, 10, 30), read: true },
    { id: 24, fromId: 7, toId: 3, subject: 'Physics club registration', body: 'Can I join the physics club for Term 2?', date: isoAt(2, 13, 40), read: false },
    { id: 25, fromId: 3, toId: 7, subject: 'Re: Physics club registration', body: 'Certainly — registration is open to Grade 9-12 students. See me after class.', date: isoAt(1, 14, 15), read: false },
    { id: 26, fromId: 10, toId: 1, subject: 'Request for transcript', body: 'I need a transcript for my university application. What is the process?', date: isoAt(1, 9, 25), read: false },
    { id: 27, fromId: 1, toId: 10, subject: 'Re: Request for transcript', body: 'Please collect the request form from the registrar and return it with your ID.', date: isoAt(0, 11, 0), read: true },
    { id: 28, fromId: 9, toId: 11, subject: 'English essay feedback', body: 'Thank you for the detailed feedback on my essay. I have revised the introduction.', date: isoAt(4, 12, 30), read: false },
    { id: 29, fromId: 1, toId: 18, subject: 'Geography field trip', body: 'Please share the risk assessment for the Grade 8 geography field trip.', date: isoAt(5, 9, 15), read: false },
    { id: 30, fromId: 18, toId: 1, subject: 'Re: Geography field trip', body: 'Attached is the risk assessment and the parent consent letter draft.', date: isoAt(4, 10, 0), read: true }
  ];

  /* ---------- support tickets with replies ---------- */
  const ticket = (id, requesterId, subject, message, priority, status, daysAgo, replies) => {
    const u = userLookup.get(requesterId);
    return { id, subject, message, priority, status, requesterId, requesterName: u.name, requesterRole: u.role, createdAt: addDaysISO(-daysAgo), replies: replies || [] };
  };
  const reply = (userId, message, daysAgo) => { const u = userLookup.get(userId); return { author: u.name, role: u.role, message, at: addDaysISO(-daysAgo) }; };
  const tickets = [
    ticket(1, 3, 'Projector calibration needed in Lab 3', 'The projector image is washed out in Lab 3.', 'High', 'open', 2, [reply(1, 'Technician scheduled for tomorrow.', 1)]),
    ticket(2, 6, 'Parent portal login link expired', 'The login link in the email has expired.', 'Medium', 'in_progress', 3, [reply(1, 'We have sent a fresh login link to your email address.', 2)]),
    ticket(3, 4, 'Grade 11 schedule update request', 'Please update the timetable for Grade 11-A.', 'Low', 'resolved', 6, [reply(1, 'Timetable updated and republished.', 5)]),
    ticket(4, 5, 'Fee receipt correction', 'My receipt shows the wrong payment date.', 'Medium', 'open', 1, []),
    ticket(5, 2, 'Survey access for new teacher', 'Please enable survey access for the new teacher account.', 'Low', 'open', 1, [reply(1, 'Access has been enabled for all teaching staff.', 0)]),
    ticket(6, 7, 'Library book request', 'Could the library stock more Grade 9 chemistry revision guides?', 'Low', 'resolved', 8, [reply(1, 'We have ordered six new copies for the library.', 6)]),
    ticket(7, 4, 'Report card print issue', 'The report card page cuts off when I print from my browser.', 'Medium', 'in_progress', 1, [reply(1, 'Please use the new Print / Save PDF button on the Report Cards page.', 0)]),
    ticket(8, 6, 'Bus route change request', 'Can my children join the Bole route bus from next week?', 'Medium', 'open', 2, []),
    ticket(9, 14, 'Access to online results', 'I cannot see my results after changing my password.', 'High', 'resolved', 5, [reply(1, 'Your account was re-linked to your student profile. Please log in again.', 4)]),
    ticket(10, 15, 'Lab safety goggles', 'We need 20 additional safety goggles for the Grade 7-9 biology practicals.', 'Medium', 'in_progress', 3, [reply(1, 'Purchase request approved; expected delivery in three days.', 2)]),
    ticket(11, 23, 'School bus pickup time', 'Can the Grade 1 bus pickup time be confirmed for next week?', 'Low', 'resolved', 7, [reply(1, 'The Grade 1 pickup time is 7:10 AM at the usual stop.', 6)]),
    ticket(12, 76, 'Fee installment plan', 'Is it possible to split the remaining Term 1 balance into two installments?', 'Medium', 'open', 1, []),
    ticket(13, 8, 'Parent association room booking', 'Could we reserve the assembly hall for the parent association meeting?', 'Low', 'resolved', 9, [reply(1, 'The assembly hall is booked for Saturday 10:00 AM.', 8)]),
    ticket(14, 9, 'Science fair project approval', 'Please confirm whether my renewable energy project is approved for the science fair.', 'Medium', 'resolved', 4, [reply(1, 'Approved — please register your display requirements by Friday.', 3)]),
    ticket(15, 16, 'Student IT accounts for Grade 6', 'New Grade 6 students need lab accounts before the first IT lesson.', 'High', 'in_progress', 2, [reply(1, 'Accounts are being created and will be ready before Thursday.', 1)])
  ];

  /* ---------- feedback with admin replies ---------- */
  const feedback = [
    { id: 1, fromName: 'Hanna Tesfaye', fromRole: 'Student', userId: 4, subject: 'More lab practice', message: 'We would like more practical sessions in physics.', rating: 4, status: 'open', reply: '', createdAt: addDaysISO(-2) },
    { id: 2, fromName: 'Mekdes Alemu', fromRole: 'Parent', userId: 6, subject: 'Parent portal clarity', message: 'The parent portal is useful; please add attendance summaries.', rating: 5, status: 'resolved', reply: 'Thank you for the suggestion — attendance summaries are now available.', createdAt: addDaysISO(-5) },
    { id: 3, fromName: 'Dawit Tadesse', fromRole: 'Teacher', userId: 3, subject: 'Add bulk grade export', message: 'A CSV export for exam marks would save time.', rating: 4, status: 'open', reply: '', createdAt: addDaysISO(-1) },
    { id: 4, fromName: 'Samuel Alemu', fromRole: 'Student', userId: 7, subject: 'Library hours', message: 'Could the library stay open later before exams?', rating: 4, status: 'resolved', reply: 'The library will remain open until 6:00 PM during exam weeks.', createdAt: addDaysISO(-9) },
    { id: 5, fromName: 'Selamawit Bekele', fromRole: 'Teacher', userId: 2, subject: 'Report card template', message: 'The new report cards look great. A subject-wise class summary would help planning.', rating: 5, status: 'resolved', reply: 'Class averages are now shown on every report card.', createdAt: addDaysISO(-6) },
    { id: 6, fromName: 'Tsegaye Tesfaye', fromRole: 'Parent', userId: 8, subject: 'School communication', message: 'Please send fee reminders earlier in the term.', rating: 4, status: 'open', reply: '', createdAt: addDaysISO(-3) },
    { id: 7, fromName: 'Yonas Girma', fromRole: 'Student', userId: 5, subject: 'Canteen options', message: 'More fruit options at the canteen would be great.', rating: 3, status: 'open', reply: '', createdAt: addDaysISO(-4) },
    { id: 8, fromName: 'Abebe Kebede', fromRole: 'Teacher', userId: 11, subject: 'Writing club venue', message: 'The writing club needs a larger room for its weekly meetings.', rating: 4, status: 'resolved', reply: 'Room 12 has been reserved for the writing club on Wednesdays.', createdAt: addDaysISO(-8) },
    { id: 9, fromName: 'Mariam Bekele', fromRole: 'Student', userId: 9, subject: 'Science fair categories', message: 'Could you add a robotics category to the science fair?', rating: 5, status: 'open', reply: '', createdAt: addDaysISO(-2) },
    { id: 10, fromName: 'Tigist Alemu', fromRole: 'Parent', userId: 76, subject: 'Bus safety', message: 'Please share the bus safety guidelines with parents each term.', rating: 4, status: 'resolved', reply: 'Bus safety guidelines are now sent at the start of each term.', createdAt: addDaysISO(-11) },
    { id: 11, fromName: 'Ruth Girma', fromRole: 'Student', userId: 13, subject: 'Maths clinic', message: 'A weekly maths clinic after school would help Grade 10 students.', rating: 5, status: 'in_progress', reply: '', createdAt: addDaysISO(-1) },
    { id: 12, fromName: 'Genet Assefa', fromRole: 'Teacher', userId: 12, subject: 'Chemistry lab gas supply', message: 'The gas supply for the chemistry lab needs a scheduled inspection.', rating: 4, status: 'open', reply: '', createdAt: addDaysISO(-2) },
    { id: 13, fromName: 'Daniel Tesfaye', fromRole: 'Student', userId: 10, subject: 'Career fair speakers', message: 'Could we invite alumni working in engineering to the career fair?', rating: 5, status: 'open', reply: '', createdAt: addDaysISO(-1) },
    { id: 14, fromName: 'Mekdes Alemu', fromRole: 'Parent', userId: 6, subject: 'Report card clarity', message: 'The subject comparison charts are very helpful. Please keep them.', rating: 5, status: 'resolved', reply: 'Thank you — we are glad the charts are useful.', createdAt: addDaysISO(-2) }
  ];

  /* ---------- knowledge base & email templates ---------- */
  const kb = [
    { id: 1, title: 'How to reset your password', category: 'Account', content: 'Use the Forgot Password link on the login page and follow the instructions sent to your email. If the email does not arrive, check spam or contact the administration office.' },
    { id: 2, title: 'Submitting a support ticket', category: 'Support', content: 'Open Contact, describe the issue, choose a priority, and submit. You can reply to updates from the ticket page and track the ticket status until it is resolved.' },
    { id: 3, title: 'Understanding fee statements', category: 'Fees', content: 'Fee statements show the total fees for your class, payments recorded and the remaining balance for the academic year. Term tuition, registration and lab fees are listed separately.' },
    { id: 4, title: 'Using the survey builder', category: 'Surveys', content: 'Administrators can create surveys, target roles or all users, add questions and view participation statistics. Active surveys appear automatically in role portals.' },
    { id: 5, title: 'Reading your report card', category: 'Academics', content: 'Report cards compare subject averages with the class average, show progress across exams, attendance and class rank. Use the term filter to view a single term or the whole year.' },
    { id: 6, title: 'Printing and saving a report card as PDF', category: 'Academics', content: 'Open Report Cards, choose the student and period, then select Print / Save PDF. The print layout hides the navigation and prints only the report card.' },
    { id: 7, title: 'Attendance policy for parents', category: 'Attendance', content: 'Parents should inform the class teacher about absences in advance. Excused absences require a short note or a message through the parent portal.' },
    { id: 8, title: 'Examination guidelines', category: 'Exams', content: 'Students must arrive 15 minutes before each exam, bring their student ID and stationery, and follow the seating plan posted on the noticeboard.' },
    { id: 9, title: 'School bus routes and times', category: 'Transport', content: 'Bus routes cover Bole, Yeka, Kirkos and Nifas Silk-Lafto. Pickup times are confirmed by the transport office at the start of each term.' },
    { id: 10, title: 'Library borrowing rules', category: 'Library', content: 'Students may borrow up to three books for two weeks. Reference books and past exam papers are for use in the library only.' },
    { id: 11, title: 'Contacting teachers through messages', category: 'Communication', content: 'Use the Messages module to contact subject teachers. Replies usually arrive within one school day; urgent matters should be raised as support tickets.' }
  ];
  const templates = [
    { id: 1, name: 'Welcome Email', subject: 'Welcome to {{school_name}}', body: 'Dear {{name}},\n\nWelcome to {{school_name}}. Your account is ready.\n\nRegards,\nAdministration' },
    { id: 2, name: 'Fee Reminder', subject: 'Fee payment reminder', body: 'Dear {{name}},\n\nThis is a friendly reminder that your fee balance is {{balance}}.\n\nRegards,\nAccounts Office' },
    { id: 3, name: 'Event Invitation', subject: 'You are invited: {{event_name}}', body: 'Dear {{name}},\n\nYou are invited to {{event_name}} on {{event_date}}.\n\nRegards,\nAdministration' },
    { id: 4, name: 'Report Card Published', subject: 'Term 1 report card is available', body: 'Dear {{name}},\n\nYour Term 1 report card is now available in the parent/student portal under Report Cards.\n\nRegards,\nAcademic Office' },
    { id: 5, name: 'Exam Timetable Notice', subject: 'Midterm examination timetable', body: 'Dear {{name}},\n\nThe midterm examination timetable has been published. Please review the dates, times and rooms carefully.\n\nRegards,\nExaminations Office' },
    { id: 6, name: 'Parent-Teacher Conference Invite', subject: 'Parent-Teacher Conference invitation', body: 'Dear {{name}},\n\nYou are invited to meet your child\'s teachers at the Parent-Teacher Conference on {{event_date}}.\n\nRegards,\nAdministration' },
    { id: 7, name: 'Survey Reminder', subject: 'Reminder: survey still open', body: 'Dear {{name}},\n\nOur current school survey is still open for responses. We value your feedback.\n\nRegards,\nAdministration' },
    { id: 8, name: 'Term Newsletter', subject: 'School newsletter — Term 1 highlights', body: 'Dear {{name}},\n\nRead the Term 1 highlights: exam results, science fair, sports day and upcoming events.\n\nRegards,\nAdministration' }
  ];

  /* ---------- surveys with responses ---------- */
  const studentUserIds = users.filter(u => u.role === 'Student').map(u => u.id);
  const parentUserIds = users.filter(u => u.role === 'Parent').map(u => u.id);
  const teacherUserIds = users.filter(u => u.role === 'Teacher').map(u => u.id);
  const allUserIds = users.map(u => u.id);
  const surveyTaken = {
    studentMod3: studentUserIds.filter(id => id % 3 === 0),
    studentMod4: studentUserIds.filter(id => id % 4 === 1),
    studentMod5: studentUserIds.filter(id => id % 5 === 2),
    parentMod3: parentUserIds.filter(id => id % 3 === 1),
    parentMod2: parentUserIds.filter(id => id % 2 === 0),
    teacherMod3: teacherUserIds.filter(id => id % 3 === 0),
    teacherMod2: teacherUserIds.filter(id => id % 2 === 1),
    allMod5: allUserIds.filter(id => id % 5 === 0)
  };
  const surveys = [
    { id: 1, title: 'Term 1 Teaching & Lab Quality Survey', description: 'Help us improve teaching quality and lab facilities in Term 1.', target: 'Student', category: 'Teaching', active: true, responses: surveyTaken.studentMod3.length, total: studentUserIds.length, questions: ['How would you rate the teaching quality this term?', 'Do you have enough lab time?', 'Which subject needs more practical sessions?', 'What should improve most?'], taken: surveyTaken.studentMod3 },
    { id: 2, title: 'Parent-Teacher Conference Feedback', description: 'Tell us how the conference worked for you.', target: 'Parent', category: 'Community', active: true, responses: surveyTaken.parentMod3.length, total: parentUserIds.length, questions: ['Was the conference well organized?', 'Did you get useful feedback about your child?', 'What could make future conferences better?'], taken: surveyTaken.parentMod3 },
    { id: 3, title: 'Curriculum Digital Tools Readiness', description: 'Teacher readiness for digital tools and e-learning.', target: 'Teacher', category: 'IT', active: true, responses: surveyTaken.teacherMod3.length, total: teacherUserIds.length, questions: ['Which digital tools do you use weekly?', 'What training do you need next?', 'How can the IT lab support your lessons?'], taken: surveyTaken.teacherMod3 },
    { id: 4, title: 'Student Wellbeing Check-in', description: 'A short anonymous wellbeing check-in for all students.', target: 'Student', category: 'Wellbeing', active: true, responses: surveyTaken.studentMod4.length, total: studentUserIds.length, questions: ['How are you feeling this term?', 'Is there anything the school can do to support you?', 'Do you have someone to talk to when you feel stressed?'], taken: surveyTaken.studentMod4 },
    { id: 5, title: 'School Communication Feedback', description: 'How can we communicate better with families and staff?', target: 'All', category: 'Communication', active: true, responses: surveyTaken.allMod5.length, total: allUserIds.length, questions: ['Which channel works best for you?', 'What information is missing?', 'How often would you like school updates?'], taken: surveyTaken.allMod5 },
    { id: 6, title: 'Term 1 Transport & Safety Survey', description: 'Feedback on bus routes, pickup times and safety.', target: 'Parent', category: 'Transport', active: false, responses: surveyTaken.parentMod2.length, total: parentUserIds.length, questions: ['Is the bus pickup time convenient?', 'Do you feel your child is safe on the bus?'], taken: surveyTaken.parentMod2 },
    { id: 7, title: 'Extracurricular Activities Survey', description: 'Help us plan clubs, sport and arts activities for next term.', target: 'Student', category: 'Activities', active: true, responses: surveyTaken.studentMod5.length, total: studentUserIds.length, questions: ['Which club would you like to join?', 'Which sport should we add?', 'How often should clubs meet?'], taken: surveyTaken.studentMod5 },
    { id: 8, title: 'Staff Workload & Development Survey', description: 'Anonymous feedback on workload and professional development.', target: 'Teacher', category: 'Staff', active: false, responses: surveyTaken.teacherMod2.length, total: teacherUserIds.length, questions: ['How manageable is your current workload?', 'Which training would help you most?'], taken: surveyTaken.teacherMod2 }
  ];

  /* ---------- bulk email history ---------- */
  const roleCount = (role) => users.filter(u => u.role === role).length;
  const bulkEmails = [
    { id: 1, date: isoAt(1, 9, 0), audience: 'All', subject: 'Term 1 report cards are now available', body: 'Dear parents and students, Term 1 report cards are available online under Report Cards.', recipients: users.length },
    { id: 2, date: isoAt(2, 8, 30), audience: 'Parent', subject: 'Fee payment deadline reminder', body: 'Dear parents, Term 1 fees are due within 20 days. Please contact the accounts office for an installment plan.', recipients: roleCount('Parent') },
    { id: 3, date: isoAt(4, 10, 15), audience: 'Teacher', subject: 'Term 1 gradebook submission reminder', body: 'Dear teachers, please finalize Term 1 marks by Friday 5:00 PM.', recipients: roleCount('Teacher') },
    { id: 4, date: isoAt(6, 12, 0), audience: 'Student', subject: 'Science Fair project registration', body: 'Dear students, project registration for the Science Fair closes next week.', recipients: roleCount('Student') },
    { id: 5, date: isoAt(9, 14, 0), audience: 'All', subject: 'Parent-Teacher Conference schedule', body: 'The Parent-Teacher Conference schedule is now available on the events calendar.', recipients: users.length }
  ];

  /* ---------- audit trail (most recent first) ---------- */
  const auditRows = [
    [0, null, null, 'System', 'Admin', 'Demo initialized', `Full showcase dataset loaded: ${students.length} students, ${teachers.length} teachers, ${parents.length} parents, ${subjects.length} subjects, ${exams.length} exams and ${results.length} results`],
    [0, 8, 15, 'Adugna Gizaw', 'Admin', 'Report card exported', 'Hanna Tesfaye · 2026/2027 · Term 1'],
    [0, 8, 5, 'Adugna Gizaw', 'Admin', 'Fees reviewed', 'Term 1 balances for all classes'],
    [1, 15, 40, 'Adugna Gizaw', 'Admin', 'Bulk email sent', 'Term 1 report cards are now available → All (107 recipients)'],
    [1, 14, 10, 'Adugna Gizaw', 'Admin', 'Announcement published', 'Report Cards Available Online'],
    [1, 12, 30, 'Selamawit Bekele', 'Teacher', 'Marks saved', 'Midterm Mathematics — 5 student(s)'],
    [1, 11, 20, 'Bekele Desta', 'Teacher', 'Attendance saved', `${addDaysISO(-1)} · Grade 8 / A`],
    [1, 10, 0, 'Adugna Gizaw', 'Admin', 'Exam created', 'Midterm Mathematics'],
    [1, 9, 30, 'Adugna Gizaw', 'Admin', 'Payment recorded', `${payments[Math.min(5, payments.length - 1)].receipt} · ${money(payments[Math.min(5, payments.length - 1)].amount)} for ${(studentLookup.get(payments[Math.min(5, payments.length - 1)].studentId) || {}).name || 'student'}`],
    [1, 9, 0, 'Adugna Gizaw', 'Admin', 'Survey created', 'Term 1 Teaching & Lab Quality Survey'],
    [2, 16, 20, 'Mekdes Alemu', 'Parent', 'Ticket created', 'Bus route change request'],
    [2, 15, 0, 'Adugna Gizaw', 'Admin', 'Ticket status changed', 'Parent portal login link expired → in_progress'],
    [2, 13, 45, 'Tigist Haile', 'Teacher', 'Marks saved', 'Final Biology — 5 student(s)'],
    [2, 11, 5, 'Adugna Gizaw', 'Admin', 'Feedback replied', 'Parent portal clarity'],
    [2, 10, 0, 'Adugna Gizaw', 'Admin', 'Bulk email sent', 'Fee payment deadline reminder → Parent (34 recipients)'],
    [2, 9, 10, 'Adugna Gizaw', 'Admin', 'Fee structure added', 'Grade 1 — Tuition (3,300.00)'],
    [3, 15, 20, 'Abebe Kebede', 'Teacher', 'Attendance saved', `${addDaysISO(-3)} · Grade 11 / A`],
    [3, 12, 0, 'Adugna Gizaw', 'Admin', 'Announcement published', 'System Maintenance Window'],
    [3, 10, 30, 'Daniel Tesfaye', 'Student', 'Feedback submitted', 'Career fair speakers'],
    [3, 9, 15, 'Adugna Gizaw', 'Admin', 'Message sent', 'Report card available → Hanna Tesfaye'],
    [4, 14, 5, 'Adugna Gizaw', 'Admin', 'Marks published', 'English Midterm — Grade 9'],
    [4, 12, 40, 'Genet Assefa', 'Teacher', 'Attendance saved', `${addDaysISO(-4)} · Grade 12 / A`],
    [4, 11, 0, 'Adugna Gizaw', 'Admin', 'Survey closed', 'Term 1 Transport & Safety Survey'],
    [4, 9, 45, 'Tsegaye Tesfaye', 'Parent', 'Ticket created', 'Parent association room booking'],
    [5, 16, 0, 'Adugna Gizaw', 'Admin', 'Payment recorded', `${payments[Math.min(11, payments.length - 1)].receipt} · ${money(payments[Math.min(11, payments.length - 1)].amount)} for ${(studentLookup.get(payments[Math.min(11, payments.length - 1)].studentId) || {}).name || 'student'}`],
    [5, 13, 30, 'Adugna Gizaw', 'Admin', 'Bulk email sent', 'Term 1 gradebook submission reminder → Teacher (12 recipients)'],
    [5, 10, 15, 'Hiwot Alemayehu', 'Teacher', 'Marks saved', 'Final Civic Education — 5 student(s)'],
    [6, 15, 10, 'Adugna Gizaw', 'Admin', 'Audit trail reviewed', 'Monthly records audit'],
    [6, 11, 25, 'Adugna Gizaw', 'Admin', 'Student updated', 'Mariam Bekele — Grade 9 / B'],
    [7, 9, 5, 'Adugna Gizaw', 'Admin', 'Payment recorded', `${payments[Math.min(17, payments.length - 1)].receipt} · ${money(payments[Math.min(17, payments.length - 1)].amount)} for ${(studentLookup.get(payments[Math.min(17, payments.length - 1)].studentId) || {}).name || 'student'}`],
    [8, 14, 30, 'Adugna Gizaw', 'Admin', 'Announcement published', 'New Library Books'],
    [9, 10, 0, 'Adugna Gizaw', 'Admin', 'Fee structure added', 'Grade 9 — Lab Fee (1,115.00)'],
    [10, 12, 20, 'Genet Assefa', 'Teacher', 'Feedback submitted', 'Chemistry lab gas supply'],
    [12, 9, 40, 'Adugna Gizaw', 'Admin', 'Backup downloaded', 'school-crm-demo-backup.json'],
    [14, 16, 0, 'Adugna Gizaw', 'Admin', 'Settings updated', 'General settings changed']
  ];
  const audit = auditRows.map(([daysAgo, hour, minute, user, role, action, detail]) => ({ time: daysAgo === 0 && hour == null ? new Date().toISOString() : isoAt(daysAgo, hour, minute), user, role, action, detail }))
    .sort((a, b) => b.time.localeCompare(a.time))
    .map((entry, index) => ({ id: index + 1, ...entry }));

  /* ---------- notifications for dashboards ---------- */
  const notifications = [
    { id: 1, title: 'Update available', message: 'School CRM v1.1.0 is ready to install from System Updates.', audience: 'Admin', date: isoAt(0, 8, 0), read: false, link: 'system-updates' },
    { id: 2, title: 'Term 1 report cards published', message: 'Report cards for all 60 students are ready to review, print and export.', audience: 'Admin', date: isoAt(0, 7, 45), read: false, link: 'report-cards' },
    { id: 3, title: 'Outstanding fee balances', message: 'Several Term 1 balances remain outstanding. Review the fee collection report.', audience: 'Admin', date: isoAt(1, 16, 0), read: false, link: 'fees' },
    { id: 4, title: '9 open support tickets', message: 'Support tickets are waiting for review or a reply.', audience: 'Admin', date: isoAt(1, 14, 30), read: true, link: 'tickets' },
    { id: 5, title: 'Marks moderation reminder', message: 'Final marks for all subjects are published. Please review your class averages.', audience: 'Teacher', date: isoAt(1, 13, 0), read: false, link: 'exams' },
    { id: 6, title: 'Parent-Teacher Conference', message: 'The conference is in two days. Review the schedule and your class list.', audience: 'Teacher', date: isoAt(1, 9, 30), read: false, link: 'events' },
    { id: 7, title: 'Attendance follow-up', message: 'Three students have attendance below 80% this year. Please follow up with their families.', audience: 'Teacher', date: isoAt(2, 10, 0), read: false, link: 'attendance' },
    { id: 8, title: 'Term 1 report card ready', message: 'Your Term 1 report card is available. Review your subject performance and progress.', audience: 'Student', date: isoAt(0, 8, 10), read: false, link: 'report-cards' },
    { id: 9, title: 'Science Fair registration', message: 'Science Fair project registration closes in five days. Sign up with your science teacher.', audience: 'Student', date: isoAt(1, 11, 0), read: false, link: 'events' },
    { id: 10, title: 'Survey available', message: 'A new wellbeing check-in and extracurricular survey are open for your response.', audience: 'Student', date: isoAt(2, 9, 0), read: true, link: 'surveys' },
    { id: 11, title: 'Report cards for your children', message: 'Term 1 report cards are available for all three linked students.', audience: 'Parent', date: isoAt(0, 8, 20), read: false, link: 'report-cards' },
    { id: 12, title: 'Fee payment reminder', message: 'Term 1 fees are due within 20 days. Contact the accounts office for an installment plan.', audience: 'Parent', date: isoAt(1, 15, 0), read: false, link: 'fees' },
    { id: 13, title: 'Parent-Teacher Conference', message: 'Conference slots are open in two days. Confirm your preferred time with the class teacher.', audience: 'Parent', date: isoAt(2, 12, 0), read: true, link: 'events' },
    { id: 14, title: 'Attendance update', message: 'Your children\'s attendance summary is available in the parent portal.', audience: 'Parent', date: isoAt(3, 9, 0), read: true, link: 'attendance' }
  ];

  return {
    __v: 2,
    seedVersion: SEED_VERSION,
    role: 'Admin',
    tab: 'dashboard',
    settings: { siteName: 'Flipper International School', academicYear: year, term: 'Term 1', currency: 'ETB', email: 'admin@flipperschool.edu', enableSurveys: true, enableNotifications: true, enableChat: true },
    users, curriculums, classes, subjects, teachers, parents, students, attendance, exams, results,
    feeStructures, payments, events, surveys, tickets, announcements, messages, feedback, kb, templates, audit, bulkEmails,
    notifications, update: defaultUpdateState()
  };
}
function loadState() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return null;
    const obj = JSON.parse(raw);
    return obj && obj.__v === 2 ? obj : null;
  } catch (e) { return null; }
}
function save() {
  try { localStorage.setItem(STORAGE_KEY, JSON.stringify(state)); } catch (e) {}
}
const loadedState = loadState();
let migratedOnLoad = false;
let state = loadedState || seedState();
if (loadedState) {
  const migration = migrateStateIfNeeded(loadedState);
  state = migration.state;
  migratedOnLoad = migration.migrated;
}
ensureStateShape();
if (migratedOnLoad) save();
const editState = {};
const ui = {
  attendance: { className: '', section: '', date: todayISO() },
  exams: { examId: null },
  fees: { editFeeId: null },
  surveys: { takeId: null },
  tickets: { ticketId: null },
  calendar: { year: new Date().getFullYear(), month: new Date().getMonth() },
  search: {},
  reportCards: { studentId: null, year: '', term: '', termSet: false },
  updates: { checking: false, modal: null, prompt: false, applying: false, progress: 0, step: 0, timer: null, checkTimer: null, autoTimer: null }
};

function currentUser() {
  return state.users.find(u => u.role === state.role) || state.users[0] || { id: 0, name: state.role, role: state.role };
}
function currentTeacher() {
  const u = currentUser();
  return state.teachers.find(t => t.userId === u.id) || null;
}
function currentParent() {
  const u = currentUser();
  return state.parents.find(p => p.userId === u.id) || null;
}
function linkedStudentIds() {
  const u = currentUser();
  if (state.role === 'Student') return state.students.filter(s => s.userId === u.id).map(s => s.id);
  if (state.role === 'Parent') { const p = currentParent(); return p ? (p.children || []).slice() : []; }
  return [];
}
function teacherClassNames() {
  const t = currentTeacher();
  if (!t) return [];
  const set = new Set();
  state.subjects.filter(s => s.teacherId === t.id).forEach(s => (s.classes || []).forEach(c => set.add(c)));
  return [...set];
}
function teacherSubjectIds() {
  const t = currentTeacher();
  if (!t) return [];
  return state.subjects.filter(s => s.teacherId === t.id).map(s => s.id);
}
function studentById(id) { return state.students.find(s => Number(s.id) === Number(id)) || null; }
function examById(id) { return state.exams.find(e => Number(e.id) === Number(id)) || null; }
function subjectById(id) { return state.subjects.find(s => Number(s.id) === Number(id)) || null; }
function subjectName(id) { const s = subjectById(id); return s ? s.name : '—'; }
function userById(id) { return state.users.find(u => Number(u.id) === Number(id)) || null; }
function feeSummary(student, year) {
  const total = state.feeStructures.filter(f => f.className === student.className && f.year === year).reduce((s, f) => s + Number(f.amount || 0), 0);
  const paid = state.payments.filter(p => p.studentId === student.id && p.year === year).reduce((s, p) => s + Number(p.amount || 0), 0);
  return { total, paid, balance: total - paid };
}
function attendanceRate(studentId) {
  const recs = state.attendance.filter(a => a.studentId === Number(studentId));
  if (!recs.length) return 0;
  const present = recs.filter(a => ['present', 'late', 'excused'].includes(a.status)).length;
  return Math.round(present / recs.length * 100);
}
function averageResult(studentId) {
  const rs = state.results.filter(r => r.studentId === Number(studentId));
  if (!rs.length) return null;
  let sum = 0, n = 0;
  rs.forEach(r => { const e = examById(r.examId); if (!e) return; const max = Number(e.maxMarks) || 100; sum += Number(r.marks) / max * 100; n++; });
  return n ? Math.round(sum / n * 10) / 10 : null;
}
function logAction(action, detail) {
  state.audit = state.audit || [];
  const u = currentUser();
  state.audit.unshift({ id: nextId('audit'), time: new Date().toISOString(), user: u.name || state.role, role: state.role, action, detail: detail || '' });
  if (state.audit.length > 300) state.audit.length = 300;
}

/* ---------- reusable form / table helpers ---------- */
function renderField(f, value) {
  const id = 'f_' + f.key;
  let input = '';
  if (f.type === 'textarea') {
    input = `<textarea id="${id}" name="${esc(f.key)}" ${f.required ? 'required' : ''} placeholder="${esc(f.placeholder || '')}">${esc(value == null ? '' : value)}</textarea>`;
  } else if (f.type === 'select') {
    const opts = typeof f.options === 'function' ? f.options() : (f.options || []);
    input = `<select id="${id}" name="${esc(f.key)}" ${f.required ? 'required' : ''}>` +
      (f.empty !== undefined ? `<option value="">${esc(f.empty)}</option>` : '') +
      opts.map(o => { const v = o && typeof o === 'object' ? o.value : o; const l = o && typeof o === 'object' ? o.label : o; return `<option value="${esc(v)}"${String(value == null ? '' : value) === String(v) ? ' selected' : ''}>${esc(l)}</option>`; }).join('') + '</select>';
  } else if (f.type === 'checkboxes') {
    const opts = typeof f.options === 'function' ? f.options() : (f.options || []);
    const vals = (Array.isArray(value) ? value : []).map(String);
    input = `<div class="checks">` + opts.map(o => { const v = o && typeof o === 'object' ? o.value : o; const l = o && typeof o === 'object' ? o.label : o; return `<label><input type="checkbox" name="${esc(f.key)}" value="${esc(v)}"${vals.includes(String(v)) ? ' checked' : ''}> ${esc(l)}</label>`; }).join('') + `</div>`;
  } else {
    const type = f.type || 'text';
    const val = Array.isArray(value) ? value.join(', ') : (value == null ? '' : value);
    input = `<input id="${id}" type="${esc(type)}" name="${esc(f.key)}" value="${esc(val)}" ${f.required ? 'required' : ''} placeholder="${esc(f.placeholder || '')}" ${f.step ? `step="${esc(f.step)}"` : ''} ${f.min !== undefined ? `min="${esc(f.min)}"` : ''}>`;
  }
  return `<div class="field ${f.full ? 'full' : ''}"><label for="${id}">${esc(f.label)}</label>${input}${f.hint ? `<div class="hint">${esc(f.hint)}</div>` : ''}</div>`;
}

function resourceName(rec, res) {
  if (!rec) return '';
  return rec.name || rec.title || rec.subject || rec.code || rec.exam_name || (res.singular + ' #' + rec.id);
}
function canManage(resourceKey) { return state.role === 'Admin'; }
function ensureLinkedUser(rec, roleName) {
  if (rec.userId) {
    const u = userById(rec.userId);
    if (u) { u.name = rec.name; if (rec.email) u.email = rec.email; u.role = roleName; if (rec.status) u.status = rec.status; if (roleName === 'Student' && rec.className) u.dept = rec.className + (rec.section ? '-' + rec.section : ''); if (roleName === 'Teacher' && rec.subject) u.dept = rec.subject; }
    return;
  }
  const id = nextId('users');
  state.users.push({ id, name: rec.name, email: rec.email || '', role: roleName, status: 'Active', dept: roleName === 'Student' ? (rec.className || 'Student') : roleName === 'Teacher' ? (rec.subject || 'Teaching') : 'Parent' });
  rec.userId = id;
}

/* ---------- generic CRUD resources ---------- */
const RESOURCES = {
  students: {
    collection: 'students', title: 'Students', singular: 'Student',
    description: 'Manage student profiles, class/section placement and portal accounts.',
    fields: [
      { key: 'name', label: 'Full name', required: true },
      { key: 'email', label: 'Email', type: 'email' },
      { key: 'className', label: 'Class', type: 'select', options: classNames, empty: 'Unassigned' },
      { key: 'section', label: 'Section', placeholder: 'e.g. A' },
      { key: 'enrollmentNo', label: 'Enrollment No.', placeholder: 'ENR-001' },
      { key: 'status', label: 'Status', type: 'select', options: STUDENT_STATUS },
      { key: 'gender', label: 'Gender', type: 'select', options: GENDERS, empty: 'Not set' },
      { key: 'dob', label: 'Date of birth', type: 'date' },
      { key: 'address', label: 'Address', full: true }
    ],
    columns: [
      { label: 'Student', render: r => `<strong>${esc(r.name)}</strong><div class="muted">${esc(r.email || '')}</div>` },
      { label: 'Class', render: r => `${esc(r.className || '—')}${r.section ? ' / ' + esc(r.section) : ''}` },
      { label: 'Enrollment', render: r => esc(r.enrollmentNo || '—') },
      { label: 'Parents', render: r => { const ps = state.parents.filter(p => (p.children || []).map(Number).includes(Number(r.id))); return ps.length ? ps.map(p => esc(p.name)).join(', ') : '—'; } },
      { label: 'Status', render: r => badge(r.status || 'Active', r.status === 'Active' ? 'green' : 'amber') }
    ],
    afterSave: (rec) => ensureLinkedUser(rec, 'Student'),
    afterDelete: (rec) => {
      state.parents.forEach(p => { p.children = (p.children || []).filter(id => Number(id) !== Number(rec.id)); });
      ['attendance', 'results', 'payments'].forEach(col => { if (rec.id) state[col] = state[col].filter(x => Number(x.studentId) !== Number(rec.id)); });
      if (rec.userId) state.users = state.users.filter(u => Number(u.id) !== Number(rec.userId));
    }
  },
  teachers: {
    collection: 'teachers', title: 'Teachers', singular: 'Teacher',
    description: 'Teaching staff profiles, qualifications and subject specialisations.',
    fields: [
      { key: 'name', label: 'Full name', required: true },
      { key: 'email', label: 'Email', type: 'email' },
      { key: 'qualification', label: 'Qualification' },
      { key: 'subject', label: 'Subject specialisation' },
      { key: 'phone', label: 'Phone' },
      { key: 'status', label: 'Status', type: 'select', options: USER_STATUS }
    ],
    columns: [
      { label: 'Teacher', render: r => `<strong>${esc(r.name)}</strong><div class="muted">${esc(r.email || '')}</div>` },
      { label: 'Qualification', render: r => esc(r.qualification || '—') },
      { label: 'Subject', render: r => esc(r.subject || '—') },
      { label: 'Phone', render: r => esc(r.phone || '—') },
      { label: 'Status', render: r => badge(r.status || 'Active', r.status === 'Active' ? 'green' : 'amber') }
    ],
    afterSave: (rec) => ensureLinkedUser(rec, 'Teacher'),
    afterDelete: (rec) => {
      state.subjects.forEach(s => { if (Number(s.teacherId) === Number(rec.id)) s.teacherId = null; });
      if (rec.userId) state.users = state.users.filter(u => Number(u.id) !== Number(rec.userId));
    }
  },
  parents: {
    collection: 'parents', title: 'Parents & Guardians', singular: 'Parent',
    description: 'Link parent accounts to students for the parent portal.',
    fields: [
      { key: 'name', label: 'Full name', required: true },
      { key: 'email', label: 'Email', type: 'email' },
      { key: 'phone', label: 'Phone' },
      { key: 'occupation', label: 'Occupation' },
      { key: 'children', label: 'Linked students', type: 'checkboxes', options: studentOptions, numeric: true, full: true, hint: 'The parent portal shows results, attendance and fees for these students.' }
    ],
    columns: [
      { label: 'Parent', render: r => `<strong>${esc(r.name)}</strong><div class="muted">${esc(r.email || '')}</div>` },
      { label: 'Phone', render: r => esc(r.phone || '—') },
      { label: 'Occupation', render: r => esc(r.occupation || '—') },
      { label: 'Children', render: r => (r.children || []).map(id => { const s = studentById(id); return s ? `<span class="chip">${esc(s.name)}</span>` : ''; }).join(' ') || '—' }
    ],
    afterSave: (rec) => ensureLinkedUser(rec, 'Parent'),
    afterDelete: (rec) => { if (rec.userId) state.users = state.users.filter(u => Number(u.id) !== Number(rec.userId)); }
  },
  classes: {
    collection: 'classes', title: 'Classes & Sections', singular: 'Class',
    description: 'Organize classes, curriculums, levels and sections.',
    fields: [
      { key: 'name', label: 'Class name', required: true, placeholder: 'e.g. Grade 9' },
      { key: 'curriculum', label: 'Curriculum', type: 'select', options: curriculumNames, empty: 'Select curriculum' },
      { key: 'level', label: 'Class level', type: 'select', options: levelNames, empty: 'Select level' },
      { key: 'sections', label: 'Sections', type: 'csv', placeholder: 'A, B, C', hint: 'Comma-separated section names' }
    ],
    columns: [
      { label: 'Class', render: r => `<strong>${esc(r.name)}</strong>` },
      { label: 'Curriculum', render: r => esc(r.curriculum || '—') },
      { label: 'Level', render: r => esc(r.level || '—') },
      { label: 'Sections', render: r => (r.sections || []).map(s => `<span class="chip">${esc(s)}</span>`).join(' ') || '—' },
      { label: 'Students', render: r => state.students.filter(s => s.className === r.name).length }
    ],
    validate: (rec, existing) => { if (state.classes.some(c => c.name.toLowerCase() === rec.name.toLowerCase() && (!existing || c.id !== existing.id))) return 'A class with that name already exists.'; return null; },
    beforeDelete: (rec) => state.students.some(s => s.className === rec.name) ? 'Move students to another class before deleting it.' : null
  },
  curriculums: {
    collection: 'curriculums', title: 'Curriculums & Class Levels', singular: 'Curriculum',
    description: 'Define curriculums and the class levels they contain.',
    fields: [
      { key: 'name', label: 'Curriculum name', required: true },
      { key: 'levels', label: 'Class levels', type: 'csv', placeholder: 'Kindergarten, Primary, Secondary, High School' },
      { key: 'description', label: 'Description', type: 'textarea', full: true }
    ],
    columns: [
      { label: 'Curriculum', render: r => `<strong>${esc(r.name)}</strong><div class="muted">${esc(r.description || '')}</div>` },
      { label: 'Levels', render: r => (r.levels || []).map(l => `<span class="chip">${esc(l)}</span>`).join(' ') || '—' },
      { label: 'Classes', render: r => state.classes.filter(c => c.curriculum === r.name).length }
    ],
    beforeDelete: (rec) => state.classes.some(c => c.curriculum === rec.name) ? 'Classes use this curriculum. Move them first.' : null
  },
  subjects: {
    collection: 'subjects', title: 'Subjects & Assignments', singular: 'Subject',
    description: 'Maintain subjects and link them to classes and teachers.',
    fields: [
      { key: 'name', label: 'Subject name', required: true },
      { key: 'code', label: 'Code', placeholder: 'e.g. MATH' },
      { key: 'teacherId', label: 'Teacher', type: 'select', options: teacherOptions, empty: 'Unassigned', numeric: true },
      { key: 'classes', label: 'Classes', type: 'checkboxes', options: () => classNames().map(n => ({ value: n, label: n })), full: true },
      { key: 'description', label: 'Description', type: 'textarea', full: true }
    ],
    columns: [
      { label: 'Subject', render: r => `<strong>${esc(r.name)}</strong>${r.code ? ' <span class="badge blue">' + esc(r.code) + '</span>' : ''}<div class="muted">${esc(r.description || '')}</div>` },
      { label: 'Classes', render: r => (r.classes || []).map(c => `<span class="chip">${esc(c)}</span>`).join(' ') || '—' },
      { label: 'Teacher', render: r => { const t = state.teachers.find(x => Number(x.id) === Number(r.teacherId)); return t ? esc(t.name) : 'Unassigned'; } }
    ],
    beforeDelete: (rec) => state.exams.some(e => Number(e.subjectId) === Number(rec.id)) ? 'Exams use this subject. Remove or reassign them first.' : null
  },
  events: {
    collection: 'events', title: 'Events & Calendar', singular: 'Event',
    description: 'School events and academic calendar entries.',
    fields: [
      { key: 'title', label: 'Event title', required: true, full: true },
      { key: 'startDate', label: 'Start date', type: 'date', required: true },
      { key: 'endDate', label: 'End date', type: 'date' },
      { key: 'description', label: 'Description', type: 'textarea', full: true }
    ],
    columns: [
      { label: 'Event', render: r => `<strong>${esc(r.title)}</strong><div class="muted">${esc(r.description || '')}</div>` },
      { label: 'Starts', render: r => esc(dateNice(r.startDate)) },
      { label: 'Ends', render: r => esc(dateNice(r.endDate)) }
    ],
    extraTop: () => calendarHtml()
  },
  kb: {
    collection: 'kb', title: 'Knowledge Base', singular: 'Article',
    description: 'Self-service help articles for students, parents and staff.',
    fields: [
      { key: 'title', label: 'Title', required: true },
      { key: 'category', label: 'Category', placeholder: 'Account, Fees, Support...' },
      { key: 'content', label: 'Content', type: 'textarea', full: true, required: true }
    ],
    columns: [
      { label: 'Article', render: r => `<strong>${esc(r.title)}</strong><div class="muted">${esc((r.content || '').slice(0, 120))}${(r.content || '').length > 120 ? '…' : ''}</div>` },
      { label: 'Category', render: r => badge(r.category || 'General', 'teal') }
    ]
  },
  templates: {
    collection: 'templates', title: 'Email Templates', singular: 'Template',
    description: 'Reusable email templates for bulk communications.',
    fields: [
      { key: 'name', label: 'Template name', required: true },
      { key: 'subject', label: 'Email subject', required: true, full: true },
      { key: 'body', label: 'Email body', type: 'textarea', full: true, required: true }
    ],
    columns: [
      { label: 'Template', render: r => `<strong>${esc(r.name)}</strong><div class="muted">${esc(r.subject || '')}</div>` },
      { label: 'Body', render: r => `<pre style="white-space:pre-wrap;font:inherit;margin:0;max-width:520px">${esc((r.body || '').slice(0, 180))}</pre>` }
    ]
  },
  announcements: {
    collection: 'announcements', title: 'Announcements', singular: 'Announcement',
    description: 'Role-targeted school announcements.',
    filterRows: rows => state.role === 'Admin' ? rows : rows.filter(a => a.audience === 'All' || a.audience === state.role),
    fields: [
      { key: 'title', label: 'Title', required: true, full: true },
      { key: 'audience', label: 'Audience', type: 'select', options: ['All', 'Admin', 'Teacher', 'Student', 'Parent'] },
      { key: 'date', label: 'Date', type: 'date', required: true },
      { key: 'body', label: 'Message', type: 'textarea', full: true, required: true }
    ],
    columns: [
      { label: 'Announcement', render: r => `<strong>${esc(r.title)}</strong><div class="muted">${esc((r.body || '').slice(0, 160))}${(r.body || '').length > 160 ? '…' : ''}</div>` },
      { label: 'Audience', render: r => badge(r.audience || 'All', 'purple') },
      { label: 'Date', render: r => esc(dateNice(r.date)) }
    ]
  },
  users: {
    collection: 'users', title: 'Users & Roles', singular: 'User',
    description: 'Role-based access control: Admin, Teacher, Student and Parent accounts.',
    fields: [
      { key: 'name', label: 'Full name', required: true },
      { key: 'email', label: 'Email', type: 'email' },
      { key: 'role', label: 'Role', type: 'select', options: ROLES },
      { key: 'status', label: 'Status', type: 'select', options: USER_STATUS },
      { key: 'dept', label: 'Department / Class', full: true }
    ],
    columns: [
      { label: 'User', render: r => `<strong>${esc(r.name)}</strong><div class="muted">${esc(r.email || '')}</div>` },
      { label: 'Role', render: r => badge(r.role, r.role === 'Admin' ? 'purple' : r.role === 'Teacher' ? 'blue' : r.role === 'Student' ? 'green' : 'teal') },
      { label: 'Status', render: r => badge(r.status || 'Active', r.status === 'Active' ? 'green' : 'amber') },
      { label: 'Department', render: r => esc(r.dept || '—') }
    ],
    beforeDelete: (rec) => (state.students.some(s => Number(s.userId) === Number(rec.id)) || state.teachers.some(t => Number(t.userId) === Number(rec.id)) || state.parents.some(p => Number(p.userId) === Number(rec.id))) ? 'Delete the linked student/teacher/parent profile instead.' : null
  }
};

function renderResource(key) {
  const res = RESOURCES[key];
  if (!res) return '';
  const manage = canManage(key);
  const source = res.filterRows ? res.filterRows(state[res.collection]) : state[res.collection];
  const term = (ui.search[key] || '').toLowerCase();
  const rows = term ? source.filter(r => JSON.stringify(r).toLowerCase().includes(term)) : source;
  const editing = editState[key] ? state[res.collection].find(r => String(r.id) === String(editState[key])) : null;

  const formHtml = manage ? `
    <div class="card">
      <div class="card-head"><h2>${editing ? 'Edit' : 'Add'} ${esc(res.singular)}</h2>${editing ? `<button class="btn secondary small" onclick="cancelEdit('${key}')">Cancel edit</button>` : ''}</div>
      <form class="form-grid" onsubmit="saveResource('${key}', event)">
        ${res.fields.map(f => renderField(f, editing ? editing[f.key] : '')).join('')}
        <div class="form-actions"><button class="btn primary" type="submit">${editing ? 'Update' : 'Add'} ${esc(res.singular)}</button></div>
      </form>
    </div>` : `<div class="notice">Read-only for your role. Administrators manage this module.</div>`;

  const cols = res.columns || [];
  const actions = manage;
  const tableRows = rows.length ? rows.map(row => `<tr>
      ${cols.map(c => `<td>${c.render ? c.render(row) : esc(row[c.key] || '')}</td>`).join('')}
      ${actions ? `<td><div class="actions">
        <button class="btn secondary small" onclick="editResource('${key}', ${Number(row.id)})">Edit</button>
        <button class="btn danger small" onclick="deleteResource('${key}', ${Number(row.id)})">Delete</button>
      </div></td>` : ''}
    </tr>`).join('') : `<tr><td colspan="${cols.length + (actions ? 1 : 0)}" class="empty">No records yet.</td></tr>`;

  return `
    <div class="page-head">
      <div><h1>${esc(res.title)}</h1><p>${esc(res.description || '')}</p></div>
      <div class="actions"><button class="btn secondary" onclick="exportCsvResource('${key}')">⬇ Export CSV</button></div>
    </div>
    ${res.extraTop ? res.extraTop() : ''}
    ${formHtml}
    <div class="card">
      <div class="card-head">
        <h2>${esc(res.title)} <span class="count">${rows.length}</span></h2>
        <div class="table-tools">
          <input class="search" data-search="${key}" placeholder="Search ${esc(res.title.toLowerCase())}..." value="${esc(ui.search[key] || '')}" oninput="onSearch('${key}', this.value)">
        </div>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr>${cols.map(c => `<th>${esc(c.label)}</th>`).join('')}${actions ? '<th>Actions</th>' : ''}</tr></thead>
          <tbody>${tableRows}</tbody>
        </table>
      </div>
    </div>`;
}

function editResource(key, id) {
  if (!canManage(key)) { toast('Read-only for your role.'); return; }
  editState[key] = id;
  render();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
function cancelEdit(key) { editState[key] = null; render(); }
function saveResource(key, event) {
  event.preventDefault();
  const res = RESOURCES[key];
  if (!canManage(key)) { toast('Read-only for your role.'); return; }
  const form = event.target;
  const existing = editState[key] ? state[res.collection].find(r => String(r.id) === String(editState[key])) : null;
  const rec = existing ? Object.assign({}, existing) : { id: nextId(res.collection) };
  for (const f of res.fields) {
    if (f.type === 'checkboxes') {
      rec[f.key] = Array.from(form.querySelectorAll(`input[name="${f.key}"]:checked`)).map(el => f.numeric ? Number(el.value) : el.value);
    } else {
      const el = form.elements[f.key];
      let val = el ? el.value : '';
      if (f.type === 'number') val = Number(val) || 0;
      else if (f.type === 'csv') val = String(val).split(',').map(x => x.trim()).filter(Boolean);
      else if (f.type === 'select' && f.numeric) val = val === '' ? null : Number(val);
      else val = String(val || '').trim();
      if (f.required && (val === '' || (Array.isArray(val) && val.length === 0))) { toast(f.label + ' is required.'); return; }
      rec[f.key] = val;
    }
  }
  if (res.validate) { const err = res.validate(rec, existing); if (err) { toast(err); return; } }
  if (res.beforeSave) { const err = res.beforeSave(rec, existing); if (err) { toast(err); return; } }
  if (!existing) state[res.collection].push(rec);
  else state[res.collection] = state[res.collection].map(r => Number(r.id) === Number(rec.id) ? rec : r);
  if (res.afterSave) res.afterSave(rec, !existing);
  const label = resourceName(rec, res) || ('#' + rec.id);
  logAction((existing ? 'Updated ' : 'Created ') + res.singular, label);
  editState[key] = null;
  save(); render(); toast(`${res.singular} ${existing ? 'updated' : 'added'} successfully.`);
}
function deleteResource(key, id) {
  const res = RESOURCES[key];
  if (!canManage(key)) { toast('Read-only for your role.'); return; }
  const rec = state[res.collection].find(r => Number(r.id) === Number(id));
  if (!rec) return;
  if (!confirm(`Delete this ${res.singular.toLowerCase()}?`)) return;
  if (res.beforeDelete) { const err = res.beforeDelete(rec); if (err) { toast(err); return; } }
  state[res.collection] = state[res.collection].filter(r => Number(r.id) !== Number(id));
  if (res.afterDelete) res.afterDelete(rec);
  logAction('Deleted ' + res.singular, resourceName(rec, res) || ('#' + id));
  save(); render(); toast(`${res.singular} deleted.`);
}
function onSearch(key, value) {
  ui.search[key] = value;
  render();
  const el = document.querySelector(`[data-search="${key}"]`);
  if (el) { el.focus(); el.setSelectionRange(value.length, value.length); }
}
function exportCsvResource(key) {
  const res = RESOURCES[key];
  const rows = res.filterRows ? res.filterRows(state[res.collection]) : state[res.collection];
  const fields = res.fields;
  const header = fields.map(f => f.label);
  const lines = [header];
  rows.forEach(r => {
    lines.push(fields.map(f => {
      let v = r[f.key];
      if (Array.isArray(v)) {
        v = v.map(x => {
          if (f.key === 'children') { const s = studentById(x); return s ? s.name : x; }
          if (f.key === 'teacherId') { const t = state.teachers.find(t => Number(t.id) === Number(x)); return t ? t.name : x; }
          return x;
        }).join('; ');
      }
      if (f.key === 'teacherId' && v != null) { const t = state.teachers.find(t => Number(t.id) === Number(v)); if (t) v = t.name; }
      return v == null ? '' : String(v);
    }));
  });
  const csv = lines.map(row => row.map(cell => `"${String(cell).replace(/"/g, '""')}"`).join(',')).join('\r\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url; a.download = key + '.csv'; a.click();
  URL.revokeObjectURL(url);
  logAction('Exported CSV', res.title); save(); toast('CSV exported.');
}

/* ---------- shared UI snippets ---------- */
function statCard(label, value, hint, color) {
  return `<div class="stat-card ${color || ''}"><div class="label">${esc(label)}</div><div class="value">${value}</div>${hint ? `<div class="hint">${hint}</div>` : ''}</div>`;
}
function barList(items) {
  if (!items.length) return '<div class="empty">No data yet.</div>';
  return items.map(it => {
    const p = it.max ? Math.min(100, Math.round(Number(it.value) / Number(it.max) * 100)) : 0;
    return `<div class="bar-row"><div class="bar-label"><span>${esc(it.label)}</span><span>${esc(it.display != null ? it.display : it.value)}</span></div><div class="bar-track"><div class="bar-fill ${it.color || ''}" style="width:${p}%"></div></div></div>`;
  }).join('');
}
function pageHead(title, desc, actions) {
  return `<div class="page-head"><div><h1>${esc(title)}</h1><p>${esc(desc || '')}</p></div><div class="actions">${actions || ''}</div></div>`;
}
function notice(msg, warn) { return `<div class="notice ${warn ? 'warn' : ''}">${msg}</div>`; }

function calendarHtml() {
  const y = ui.calendar.year, m = ui.calendar.month;
  const first = new Date(y, m, 1);
  const startDow = (first.getDay() + 6) % 7;
  const days = new Date(y, m + 1, 0).getDate();
  const today = todayISO();
  let cells = '';
  for (let i = 0; i < startDow; i++) cells += '<div class="cal-cell blank"></div>';
  for (let d = 1; d <= days; d++) {
    const iso = y + '-' + pad2(m + 1) + '-' + pad2(d);
    const evs = state.events.filter(e => e.startDate === iso || (e.startDate <= iso && e.endDate && e.endDate >= iso));
    cells += `<div class="cal-cell ${iso === today ? 'today' : ''}"><div class="cal-date">${d}</div>${evs.map(e => `<div class="cal-event" title="${esc(e.title)}">${esc(e.title)}</div>`).join('')}</div>`;
  }
  const label = new Date(y, m, 1).toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
  return `<div class="card"><div class="card-head"><h2>📅 ${esc(label)}</h2><div class="actions"><button class="btn secondary small" onclick="shiftCalendar(-1)">‹ Prev</button><button class="btn secondary small" onclick="shiftCalendar(0)">Today</button><button class="btn secondary small" onclick="shiftCalendar(1)">Next ›</button></div></div><div class="calendar"><div class="cal-grid">${['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map(d => `<div class="cal-dow">${d}</div>`).join('')}${cells}</div></div></div>`;
}
function shiftCalendar(delta) {
  if (delta === 0) { const n = new Date(); ui.calendar.year = n.getFullYear(); ui.calendar.month = n.getMonth(); }
  else { const d = new Date(ui.calendar.year, ui.calendar.month + delta, 1); ui.calendar.year = d.getFullYear(); ui.calendar.month = d.getMonth(); }
  render();
}

/* ---------- notifications ---------- */
function notificationsForRole() {
  const list = (state.notifications || []).filter(n => n.audience === 'All' || n.audience === state.role);
  return list.slice().sort((a, b) => String(b.date || '').localeCompare(String(a.date || '')));
}
function unreadNotificationCount() { return notificationsForRole().filter(n => !n.read).length; }
function notificationCardHtml() {
  const list = notificationsForRole();
  const unread = list.filter(n => !n.read).length;
  return `<div class="card" id="notificationsCard">
    <div class="card-head"><h2>🔔 Notifications <span class="count">${list.length}</span>${unread ? ' ' + badge(unread + ' unread', 'blue') : ''}</h2>${unread ? `<button class="btn secondary small" onclick="markAllNotificationsRead()">Mark all read</button>` : ''}</div>
    ${list.length ? list.map(n => `<div class="message-card"${n.read ? '' : ' style="border-left:4px solid var(--blue)"'}><div class="message-head"><strong>${esc(n.title)}</strong><div class="actions">${n.read ? badge('Read', 'green') : badge('Unread', 'blue')}</div></div><div class="muted">${esc(dateTimeNice(n.date))}</div><p style="margin:6px 0 0">${esc(n.message)}</p><div class="actions" style="margin-top:8px">${n.link ? `<button class="btn secondary small" onclick="openNotification(${Number(n.id)})">Open</button>` : ''}${n.read ? '' : `<button class="btn ghost small" onclick="markNotificationRead(${Number(n.id)})">Mark as read</button>`}</div></div>`).join('') : '<div class="empty">No notifications yet.</div>'}
  </div>`;
}
function markNotificationRead(id) {
  const n = (state.notifications || []).find(x => Number(x.id) === Number(id));
  if (!n || n.read) return;
  n.read = true; save(); render();
}
function markAllNotificationsRead() {
  let changed = 0;
  (state.notifications || []).forEach(n => { if (!n.read && (n.audience === 'All' || n.audience === state.role)) { n.read = true; changed++; } });
  if (!changed) return;
  save(); render(); toast('Notifications marked as read.');
}
function openNotification(id) {
  const n = (state.notifications || []).find(x => Number(x.id) === Number(id));
  if (!n) return;
  if (!n.read) { n.read = true; save(); }
  const item = n.link ? findNavItem(n.link) : null;
  if (item && itemAllowed(item)) { go(item.id); return; }
  render();
}

/* ---------- dashboards ---------- */
function renderDashboard() {
  if (state.role === 'Student' || state.role === 'Parent') return renderPortalDashboard();
  if (state.role === 'Teacher') return renderTeacherDashboard();
  return renderAdminDashboard();
}
function renderAdminDashboard() {
  const today = todayISO();
  const todayAtt = state.attendance.filter(a => a.date === today);
  const attCounts = { present: 0, absent: 0, late: 0, excused: 0 };
  todayAtt.forEach(a => { if (attCounts[a.status] != null) attCounts[a.status]++; });
  const year = state.settings.academicYear;
  let expected = 0, paid = 0;
  state.students.forEach(s => { const f = feeSummary(s, year); expected += f.total; paid += f.paid; });
  const openTickets = state.tickets.filter(t => t.status !== 'resolved');
  const activeSurveys = state.surveys.filter(s => s.active);
  const upcoming = state.events.filter(e => e.startDate >= today).sort((a, b) => a.startDate.localeCompare(b.startDate)).slice(0, 5);
  const recentTickets = state.tickets.slice().sort((a, b) => String(b.createdAt || '').localeCompare(String(a.createdAt || ''))).slice(0, 5);
  const recentAudit = state.audit.slice(0, 6);
  const quick = `<button class="btn secondary small" onclick="go('attendance')">🗓️ Attendance</button><button class="btn secondary small" onclick="go('students')">🎓 Students</button><button class="btn secondary small" onclick="go('exams')">📝 Exams</button><button class="btn secondary small" onclick="go('fees')">💳 Fees</button><button class="btn secondary small" onclick="go('surveys')">📋 Surveys</button><button class="btn secondary small" onclick="go('tickets')">🎫 Tickets</button>`;
  return `
    ${pageHead('Dashboard', `School overview · ${state.settings.academicYear} · ${state.settings.term}`, quick)}
    <div class="stats-grid">
      ${statCard('Total Students', state.students.length, `${state.students.filter(s => s.status === 'Active').length} active`, 'blue')}
      ${statCard('Teachers', state.teachers.length, 'Teaching staff', 'green')}
      ${statCard('Parents', state.parents.length, 'Linked guardians', 'teal')}
      ${statCard('Classes', state.classes.length, `${state.subjects.length} subjects`, 'purple')}
      ${statCard('Attendance Today', todayAtt.length ? pct(attCounts.present + attCounts.late + attCounts.excused, todayAtt.length) + '%' : '—', `${todayAtt.length} records`, 'green')}
      ${statCard('Fees Collected', money(paid) + ' ' + state.settings.currency, `Outstanding ${money(expected - paid)}`, 'amber')}
      ${statCard('Open Tickets', openTickets.length, `${state.tickets.length} total tickets`, 'red')}
      ${statCard('Active Surveys', activeSurveys.length, `${state.surveys.length} surveys`, 'purple')}
    </div>
    <div class="grid-2">
      <div class="card"><h2>Fee collection</h2>${barList([
        { label: 'Collected', value: paid, max: expected || 1, display: money(paid), color: 'green' },
        { label: 'Outstanding', value: Math.max(0, expected - paid), max: expected || 1, display: money(Math.max(0, expected - paid)), color: 'red' }
      ])}<div class="muted">Expected ${money(expected)} ${esc(state.settings.currency)} for ${esc(year)}.</div></div>
      <div class="card"><h2>Attendance today</h2>${barList(ATT_STATUSES.map(st => ({
        label: st.charAt(0).toUpperCase() + st.slice(1), value: attCounts[st], max: todayAtt.length || 1,
        display: attCounts[st], color: st === 'present' ? 'green' : st === 'absent' ? 'red' : st === 'late' ? 'amber' : 'blue'
      })))}</div>
    </div>
    <div class="grid-2">
      <div class="card"><h2>Upcoming events</h2>${upcoming.length ? `<ul class="event-list">${upcoming.map(e => `<li><div class="event-date">${esc(dateNice(e.startDate).replace(/,.*$/, ''))}</div><div><strong>${esc(e.title)}</strong><div class="muted">${esc(e.description || '')}</div></div></li>`).join('')}</ul>` : '<div class="empty">No upcoming events.</div>'}</div>
      <div class="card"><h2>Recent tickets</h2>${recentTickets.length ? recentTickets.map(t => `<div class="ticket-card"><div class="ticket-head"><strong>${esc(t.subject)}</strong>${badge(t.status.replace('_', ' '), t.status === 'resolved' ? 'green' : t.status === 'open' ? 'blue' : 'amber')}</div><div class="muted">${esc(t.requesterName)} · ${esc(t.priority)} priority · ${esc(dateNice(t.createdAt))}</div></div>`).join('') : '<div class="empty">No tickets yet.</div>'}</div>
    </div>
    <div class="grid-2">
      <div class="card"><h2>Survey participation</h2>${barList(activeSurveys.map(s => ({ label: s.title, value: s.responses, max: s.total || 1, display: `${s.responses}/${s.total}`, color: 'purple' })))}</div>
      <div class="card"><h2>Recent activity</h2>${recentAudit.length ? `<div class="table-wrap"><table><thead><tr><th>User</th><th>Action</th><th>When</th></tr></thead><tbody>${recentAudit.map(a => `<tr><td>${esc(a.user)}</td><td><strong>${esc(a.action)}</strong><div class="muted">${esc(a.detail || '')}</div></td><td class="muted">${esc(dateNice(String(a.time).slice(0, 10)))}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No activity yet.</div>'}</div>
    </div>
    ${notificationCardHtml()}`;
}
function renderTeacherDashboard() {
  const t = currentTeacher();
  if (!t) return notice('No teacher profile is linked to this account.');
  const classes = teacherClassNames();
  const subs = state.subjects.filter(s => Number(s.teacherId) === Number(t.id));
  const myStudents = state.students.filter(s => classes.includes(s.className));
  const today = todayISO();
  const todayAtt = state.attendance.filter(a => a.date === today && classes.includes(a.className));
  const attRate = todayAtt.length ? pct(todayAtt.filter(a => ['present', 'late', 'excused'].includes(a.status)).length, todayAtt.length) + '%' : '—';
  const classExams = state.exams.filter(e => classes.includes(e.className) && subs.some(s => Number(s.id) === Number(e.subjectId)));
  const upcomingExams = classExams.filter(e => e.date >= today).sort((a, b) => String(a.date).localeCompare(String(b.date)));
  const upcoming = state.events.filter(e => e.startDate >= today).sort((a, b) => a.startDate.localeCompare(b.startDate)).slice(0, 4);
  const anns = state.announcements.filter(a => a.audience === 'All' || a.audience === 'Teacher').slice(0, 4);
  const quick = `<button class="btn secondary small" onclick="go('attendance')">🗓️ Mark Attendance</button><button class="btn secondary small" onclick="go('exams')">📝 Enter Marks</button><button class="btn secondary small" onclick="go('surveys')">📋 Surveys</button><button class="btn secondary small" onclick="go('students')">🎓 Students</button>`;
  return `
    ${pageHead('Teacher Dashboard', `Welcome, ${t.name} · ${t.subject}`, quick)}
    <div class="stats-grid">
      ${statCard('My Classes', classes.length, classes.join(', ') || '—', 'blue')}
      ${statCard('My Subjects', subs.length, subs.map(s => s.name).join(', ') || '—', 'purple')}
      ${statCard('My Students', myStudents.length, 'Across my classes', 'green')}
      ${statCard('Attendance Today', attRate, `${todayAtt.length} records`, 'teal')}
      ${statCard('Upcoming Exams', upcomingExams.length, 'For my classes', 'amber')}
    </div>
    <div class="grid-2">
      <div class="card"><h2>My subjects</h2>${subs.length ? `<div class="table-wrap"><table><thead><tr><th>Subject</th><th>Code</th><th>Classes</th></tr></thead><tbody>${subs.map(s => `<tr><td><strong>${esc(s.name)}</strong></td><td>${esc(s.code || '—')}</td><td>${(s.classes || []).map(c => `<span class="chip">${esc(c)}</span>`).join(' ')}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No subjects assigned.</div>'}</div>
      <div class="card"><h2>Upcoming exams</h2>${upcomingExams.length ? `<div class="table-wrap"><table><thead><tr><th>Exam</th><th>Class</th><th>Date</th></tr></thead><tbody>${upcomingExams.map(e => `<tr><td><strong>${esc(e.name)}</strong><div class="muted">${esc(e.type)}</div></td><td>${esc(e.className)}${e.section ? '-' + esc(e.section) : ''}</td><td>${esc(dateNice(e.date))}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No exams.</div>'}</div>
    </div>
    <div class="grid-2">
      <div class="card"><h2>Upcoming events</h2>${upcoming.length ? `<ul class="event-list">${upcoming.map(e => `<li><div class="event-date">${esc(dateNice(e.startDate).replace(/,.*$/, ''))}</div><div><strong>${esc(e.title)}</strong><div class="muted">${esc(e.description || '')}</div></div></li>`).join('')}</ul>` : '<div class="empty">No upcoming events.</div>'}</div>
      <div class="card"><h2>Announcements</h2>${anns.length ? anns.map(a => `<div class="message-card"><div class="message-head"><strong>${esc(a.title)}</strong>${badge(a.audience, 'purple')}</div><div class="muted">${esc(dateNice(a.date))}</div><p style="margin:6px 0 0">${esc(a.body)}</p></div>`).join('') : '<div class="empty">No announcements.</div>'}</div>
    </div>
    ${notificationCardHtml()}`;
}
function renderPortalDashboard() {
  const ids = linkedStudentIds();
  if (!ids.length) return notice('No student profile is linked to this account yet. Ask the school administrator to link it.');
  const year = state.settings.academicYear;
  const students = ids.map(studentById).filter(Boolean);
  let balance = 0, avgSum = 0, avgN = 0, attSum = 0;
  students.forEach(s => {
    const f = feeSummary(s, year); balance += f.balance;
    const a = averageResult(s.id); if (a != null) { avgSum += a; avgN++; }
    attSum += attendanceRate(s.id);
  });
  const today = todayISO();
  const upcoming = state.events.filter(e => e.startDate >= today).sort((a, b) => a.startDate.localeCompare(b.startDate)).slice(0, 5);
  const anns = state.announcements.filter(a => a.audience === 'All' || a.audience === state.role).slice(0, 4);
  const recentResults = state.results.filter(r => ids.includes(Number(r.studentId))).map(r => ({ r, e: examById(r.examId) })).filter(x => x.e).sort((a, b) => String(b.e.date || '').localeCompare(String(a.e.date || ''))).slice(0, 6);
  const pendingSurveys = state.surveys.filter(s => s.active && (s.target === 'All' || s.target === state.role) && !(s.taken || []).includes(currentUser().id));
  const quick = `<button class="btn secondary small" onclick="go('results')">🏅 My Results</button><button class="btn secondary small" onclick="go('attendance')">🗓️ My Attendance</button><button class="btn secondary small" onclick="go('fees')">💳 My Fees</button><button class="btn secondary small" onclick="go('surveys')">📋 Surveys</button>`;
  return `
    ${pageHead(state.role === 'Parent' ? 'Parent Dashboard' : 'Student Dashboard', `${students.length} linked student(s) · ${state.settings.academicYear}`, quick)}
    <div class="stats-grid">
      ${statCard('Linked Students', students.length, students.map(s => s.name).join(', '), 'blue')}
      ${statCard('Average Result', avgN ? (Math.round(avgSum / avgN * 10) / 10) + '%' : '—', 'Across published results', 'green')}
      ${statCard('Attendance Rate', students.length ? Math.round(attSum / students.length) + '%' : '—', 'Present/late/excused', 'teal')}
      ${statCard('Fee Balance', money(balance) + ' ' + state.settings.currency, `For ${year}`, balance > 0 ? 'red' : 'green')}
      ${statCard('Pending Surveys', pendingSurveys.length, 'Awaiting your response', 'purple')}
    </div>
    <div class="grid-2">
      <div class="card"><h2>Recent results</h2>${recentResults.length ? `<div class="table-wrap"><table><thead><tr><th>Student</th><th>Exam</th><th>Score</th><th>Grade</th></tr></thead><tbody>${recentResults.map(x => { const s = studentById(x.r.studentId); const p = pct(Number(x.r.marks), Number(x.e.maxMarks) || 100); return `<tr><td>${esc(s ? s.name : '—')}</td><td><strong>${esc(x.e.name)}</strong><div class="muted">${esc(dateNice(x.e.date))}</div></td><td>${esc(x.r.marks)} / ${esc(x.e.maxMarks)}</td><td>${badge(x.r.grade || grade(p), x.r.grade === 'F' ? 'red' : 'green')}</td></tr>`; }).join('')}</tbody></table></div>` : '<div class="empty">No results published yet.</div>'}</div>
      <div class="card"><h2>Upcoming events</h2>${upcoming.length ? `<ul class="event-list">${upcoming.map(e => `<li><div class="event-date">${esc(dateNice(e.startDate).replace(/,.*$/, ''))}</div><div><strong>${esc(e.title)}</strong><div class="muted">${esc(e.description || '')}</div></div></li>`).join('')}</ul>` : '<div class="empty">No upcoming events.</div>'}</div>
    </div>
    <div class="card"><h2>Announcements</h2>${anns.length ? anns.map(a => `<div class="message-card"><div class="message-head"><strong>${esc(a.title)}</strong>${badge(a.audience, 'purple')}</div><div class="muted">${esc(dateNice(a.date))}</div><p style="margin:6px 0 0">${esc(a.body)}</p></div>`).join('') : '<div class="empty">No announcements.</div>'}</div>
    ${notificationCardHtml()}`;
}

/* ---------- attendance ---------- */
function setAttendanceField(field, value) {
  ui.attendance[field] = value;
  if (field === 'className') {
    const cls = state.classes.find(c => c.name === value);
    ui.attendance.section = cls && cls.sections && cls.sections.length ? cls.sections[0] : '';
  }
  render();
}
function markAllAttendance(status) { document.querySelectorAll('.att-status').forEach(sel => { sel.value = status; }); }
function saveAttendance() {
  if (!['Admin', 'Teacher'].includes(state.role)) { toast('Read-only for your role.'); return; }
  const { className, section, date } = ui.attendance;
  const students = state.students.filter(s => s.className === className && (!section || s.section === section));
  if (!students.length) { toast('No students in this class/section.'); return; }
  students.forEach(s => {
    const sel = document.getElementById('att-status-' + s.id);
    const rem = document.getElementById('att-remarks-' + s.id);
    const status = sel ? sel.value : 'present';
    const remarks = rem ? rem.value.trim() : '';
    let rec = state.attendance.find(a => Number(a.studentId) === Number(s.id) && a.date === date);
    if (rec) Object.assign(rec, { className, section, status, remarks });
    else state.attendance.push({ id: nextId('attendance'), studentId: s.id, className, section, date, status, remarks });
  });
  logAction('Attendance saved', `${date} · ${className}${section ? ' / ' + section : ''}`);
  save(); render(); toast('Attendance saved for ' + students.length + ' student(s).');
}
function renderAttendancePage() {
  if (state.role === 'Student' || state.role === 'Parent') return renderPortalAttendance();
  const allowed = state.role === 'Admin' ? classNames() : teacherClassNames();
  if (!allowed.length) return notice('No classes are assigned to your account yet.');
  if (!allowed.includes(ui.attendance.className)) { ui.attendance.className = allowed[0]; ui.attendance.section = ''; }
  const cls = state.classes.find(c => c.name === ui.attendance.className);
  const secs = cls ? (cls.sections || []) : [];
  if (!secs.includes(ui.attendance.section)) ui.attendance.section = secs[0] || '';
  if (!ui.attendance.date) ui.attendance.date = todayISO();
  const { className, section, date } = ui.attendance;
  const students = state.students.filter(s => s.className === className && (!section || s.section === section));
  const records = state.attendance.filter(a => a.date === date && a.className === className && (!section || a.section === section));
  const map = new Map(records.map(r => [Number(r.studentId), r]));
  const counts = { present: 0, absent: 0, late: 0, excused: 0 };
  records.forEach(r => { if (counts[r.status] != null) counts[r.status]++; });
  return `
    ${pageHead('Attendance', 'Mark daily attendance by class, section and date.', `<button class="btn secondary small" onclick="go('reports')">📈 Reports</button>`)}
    <div class="card">
      <form class="form-grid" onsubmit="return false">
        <div class="field"><label>Class</label><select onchange="setAttendanceField('className', this.value)">${allowed.map(c => `<option${c === className ? ' selected' : ''}>${esc(c)}</option>`).join('')}</select></div>
        <div class="field"><label>Section</label><select onchange="setAttendanceField('section', this.value)">${secs.length ? secs.map(s => `<option${s === section ? ' selected' : ''}>${esc(s)}</option>`).join('') : '<option value="">—</option>'}</select></div>
        <div class="field"><label>Date</label><input type="date" value="${esc(date)}" onchange="setAttendanceField('date', this.value)"></div>
      </form>
    </div>
    <div class="stats-grid">${ATT_STATUSES.map(st => statCard(st.charAt(0).toUpperCase() + st.slice(1), counts[st], `${date}`, st === 'present' ? 'green' : st === 'absent' ? 'red' : st === 'late' ? 'amber' : 'blue')).join('')}</div>
    <div class="card">
      <div class="card-head"><h2>Mark Attendance — ${esc(className)}${section ? ' / ' + esc(section) : ''} <span class="count">${students.length}</span></h2><button class="btn secondary small" onclick="markAllAttendance('present')">Mark all present</button></div>
      ${students.length ? `<div class="table-wrap"><table><thead><tr><th>Student</th><th>Class</th><th>Status</th><th>Remarks</th></tr></thead><tbody>
        ${students.map(s => { const r = map.get(Number(s.id)); const cur = r ? r.status : 'present'; return `<tr><td><strong>${esc(s.name)}</strong><div class="muted">${esc(s.email || '')}</div></td><td>${esc(s.className)} / ${esc(s.section || '')}</td><td><select class="att-status" id="att-status-${s.id}">${ATT_STATUSES.map(st => `<option value="${st}"${st === cur ? ' selected' : ''}>${st.charAt(0).toUpperCase() + st.slice(1)}</option>`).join('')}</select></td><td><input id="att-remarks-${s.id}" value="${esc(r ? r.remarks : '')}" placeholder="Optional remark"></td></tr>`; }).join('')}
      </tbody></table></div><div class="actions" style="margin-top:10px"><button class="btn success" onclick="saveAttendance()">💾 Save Attendance</button></div>` : '<div class="empty">No students are assigned to this class/section.</div>'}
    </div>`;
}
function renderPortalAttendance() {
  const ids = linkedStudentIds();
  if (!ids.length) return notice('No student profile is linked to this account yet.');
  const records = state.attendance.filter(a => ids.includes(Number(a.studentId))).sort((a, b) => b.date.localeCompare(a.date));
  return `
    ${pageHead('Attendance', 'Attendance history for your linked student(s).')}
    <div class="stats-grid">${ids.map(id => { const s = studentById(id); if (!s) return ''; const recs = state.attendance.filter(a => Number(a.studentId) === Number(id)); const c = { present: 0, absent: 0, late: 0, excused: 0 }; recs.forEach(r => { if (c[r.status] != null) c[r.status]++; }); return statCard(s.name, attendanceRate(id) + '%', `${recs.length} record(s) · ${c.present} present · ${c.absent} absent · ${c.late} late`, 'green'); }).join('')}</div>
    <div class="card"><h2>Attendance Records</h2>${records.length ? `<div class="table-wrap"><table><thead><tr><th>Student</th><th>Date</th><th>Class</th><th>Status</th><th>Remarks</th></tr></thead><tbody>${records.map(r => { const s = studentById(r.studentId); return `<tr><td><strong>${esc(s ? s.name : '—')}</strong></td><td>${esc(dateNice(r.date))}</td><td>${esc(r.className)} / ${esc(r.section || '')}</td><td>${badge(r.status, r.status === 'absent' ? 'red' : r.status === 'late' ? 'amber' : 'green')}</td><td>${esc(r.remarks || '')}</td></tr>`; }).join('')}</tbody></table></div>` : '<div class="empty">No attendance records yet.</div>'}</div>`;
}

/* ---------- exams & results ---------- */
function examAllowedForRole(exam) {
  if (state.role === 'Admin') return true;
  return teacherClassNames().includes(exam.className);
}
function saveExam(event) {
  event.preventDefault();
  const f = event.target;
  const rec = {
    id: nextId('exams'),
    name: (f.elements.name.value || '').trim(),
    type: f.elements.type.value,
    className: f.elements.className.value,
    section: (f.elements.section.value || '').trim().toUpperCase(),
    subjectId: f.elements.subjectId.value ? Number(f.elements.subjectId.value) : null,
    date: f.elements.date.value,
    maxMarks: Number(f.elements.maxMarks.value) || 100,
    term: (f.elements.term.value || '').trim() || state.settings.term,
    year: (f.elements.year.value || '').trim() || state.settings.academicYear
  };
  if (!rec.name || !rec.className) { toast('Exam name and class are required.'); return; }
  state.exams.push(rec);
  logAction('Exam created', rec.name);
  save(); ui.exams.examId = rec.id; render(); toast('Exam created.');
}
function deleteExam(id) {
  if (!confirm('Delete this exam and its results?')) return;
  const e = examById(id);
  state.exams = state.exams.filter(x => Number(x.id) !== Number(id));
  state.results = state.results.filter(r => Number(r.examId) !== Number(id));
  if (Number(ui.exams.examId) === Number(id)) ui.exams.examId = null;
  logAction('Exam deleted', e ? e.name : '#' + id);
  save(); render(); toast('Exam deleted.');
}
function openExam(id) { ui.exams.examId = Number(id); render(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
function saveExamMarks(examId) {
  const exam = examById(examId);
  if (!exam) return;
  if (!['Admin', 'Teacher'].includes(state.role)) { toast('Read-only for your role.'); return; }
  const max = Number(exam.maxMarks) || 100;
  const students = state.students.filter(s => s.className === exam.className && (!exam.section || s.section === exam.section));
  let saved = 0;
  students.forEach(s => {
    const el = document.getElementById('mark-' + s.id);
    const rem = document.getElementById('remark-' + s.id);
    if (!el || el.value === '') return;
    const marks = Math.max(0, Math.min(max, Number(el.value)));
    const g = grade(marks / max * 100);
    let rec = state.results.find(r => Number(r.examId) === Number(examId) && Number(r.studentId) === Number(s.id));
    if (rec) Object.assign(rec, { marks, grade: g, remarks: rem ? rem.value.trim() : '' });
    else state.results.push({ id: nextId('results'), examId: Number(examId), studentId: s.id, marks, grade: g, remarks: rem ? rem.value.trim() : '' });
    saved++;
  });
  logAction('Marks saved', `${exam.name} — ${saved} student(s)`);
  save(); render(); toast(saved + ' result(s) saved.');
}
function renderExamsPage() {
  if (state.role === 'Student' || state.role === 'Parent') return renderResultsPage();
  const allowedClasses = state.role === 'Admin' ? classNames() : teacherClassNames();
  const allowedSubjects = state.role === 'Admin' ? state.subjects : state.subjects.filter(s => Number(s.teacherId) === Number((currentTeacher() || {}).id));
  if (!allowedClasses.length) return notice('No classes are assigned to your account yet.');
  const exams = state.exams.filter(e => state.role === 'Admin' || (allowedClasses.includes(e.className) && allowedSubjects.some(s => Number(s.id) === Number(e.subjectId))));
  if (ui.exams.examId && !exams.some(e => Number(e.id) === Number(ui.exams.examId))) ui.exams.examId = null;
  const selected = ui.exams.examId ? examById(ui.exams.examId) : null;
  const examFields = [
    { key: 'name', label: 'Exam name', required: true, placeholder: 'e.g. Midterm Mathematics' },
    { key: 'type', label: 'Type', type: 'select', options: EXAM_TYPES },
    { key: 'className', label: 'Class', type: 'select', options: () => allowedClasses, required: true },
    { key: 'section', label: 'Section (optional)', placeholder: 'e.g. A' },
    { key: 'subjectId', label: 'Subject', type: 'select', options: () => allowedSubjects.map(s => ({ value: s.id, label: s.name })), empty: 'Select subject', numeric: true },
    { key: 'date', label: 'Exam date', type: 'date' },
    { key: 'maxMarks', label: 'Max marks', type: 'number', min: 1, step: '0.01', required: true },
    { key: 'term', label: 'Term' },
    { key: 'year', label: 'Academic year' }
  ];
  const defaults = { type: 'Midterm', maxMarks: 100, term: state.settings.term, year: state.settings.academicYear };
  const examStats = new Map();
  const resultExamMap = new Map(state.exams.map(e => [Number(e.id), e]));
  state.results.forEach(r => {
    const exam = resultExamMap.get(Number(r.examId));
    if (!exam) return;
    const entry = examStats.get(Number(exam.id)) || { count: 0, sum: 0 };
    entry.count++;
    entry.sum += Number(r.marks) / (Number(exam.maxMarks) || 100) * 100;
    examStats.set(Number(exam.id), entry);
  });
  const scopedResultCount = exams.reduce((sum, e) => sum + ((examStats.get(Number(e.id)) || {}).count || 0), 0);
  let marksHtml = '';
  if (selected) {
    const students = state.students.filter(s => s.className === selected.className && (!selected.section || s.section === selected.section));
    const resMap = new Map(state.results.filter(r => Number(r.examId) === Number(selected.id)).map(r => [Number(r.studentId), r]));
    marksHtml = `<div class="card"><div class="card-head"><h2>Enter Marks — ${esc(selected.name)} <span class="count">${students.length}</span></h2><button class="btn secondary small" onclick="ui.exams.examId=null; render()">Close</button></div><div class="muted" style="margin-bottom:8px">${esc(selected.className)}${selected.section ? ' / ' + esc(selected.section) : ''} · ${esc(subjectName(selected.subjectId))} · Max ${esc(selected.maxMarks)}</div>${students.length ? `<div class="table-wrap"><table><thead><tr><th>Student</th><th>Marks</th><th>Grade</th><th>Remarks</th></tr></thead><tbody>${students.map(s => { const r = resMap.get(Number(s.id)); return `<tr><td><strong>${esc(s.name)}</strong></td><td><input id="mark-${s.id}" type="number" min="0" max="${esc(selected.maxMarks)}" step="0.01" value="${r ? esc(r.marks) : ''}" placeholder="out of ${esc(selected.maxMarks)}"></td><td>${badge(r ? r.grade : '—', r && r.grade === 'F' ? 'red' : 'green')}</td><td><input id="remark-${s.id}" value="${esc(r ? r.remarks : '')}" placeholder="Optional remark"></td></tr>`; }).join('')}</tbody></table></div><div class="actions" style="margin-top:10px"><button class="btn success" onclick="saveExamMarks(${Number(selected.id)})">💾 Save &amp; Publish Results</button></div>` : '<div class="empty">No students in this class/section.</div>'}</div>`;
  }
  return `
    ${pageHead('Exams & Results', 'Create exams, enter marks and publish grades to the student portal.', `<button class="btn secondary small" onclick="go('subjects')">📘 Subjects</button>`)}
    ${state.role === 'Admin' ? `<div class="card"><h2>Create Exam</h2><form class="form-grid" onsubmit="saveExam(event)">${examFields.map(f => renderField(f, defaults[f.key] || '')).join('')}<div class="form-actions"><button class="btn success" type="submit">Create Exam</button></div></form></div>` : ''}
    <div class="card"><h2>Exams <span class="count">${exams.length}</span></h2><div class="muted" style="margin-bottom:8px">Showing all ${exams.length} exam(s) in scope with ${scopedResultCount} published result(s). Enter marks from any exam row.</div>${exams.length ? `<div class="table-wrap"><table><thead><tr><th>Exam</th><th>Class</th><th>Subject</th><th>Date</th><th>Results</th><th>Average</th><th>Actions</th></tr></thead><tbody>${exams.map(e => { const stats = examStats.get(Number(e.id)) || { count: 0, sum: 0 }; const avg = stats.count ? Math.round(stats.sum / stats.count) + '%' : '—'; return `<tr><td><strong>${esc(e.name)}</strong><div class="muted">${esc(e.type)} · ${esc(e.term)} · ${esc(e.year)}</div></td><td>${esc(e.className)}${e.section ? ' / ' + esc(e.section) : ''}</td><td>${esc(subjectName(e.subjectId))}</td><td>${esc(dateNice(e.date))}</td><td>${badge(stats.count + ' entered', 'blue')}</td><td>${avg}</td><td><div class="actions"><button class="btn secondary small" onclick="openExam(${Number(e.id)})">Marks</button>${state.role === 'Admin' ? `<button class="btn danger small" onclick="deleteExam(${Number(e.id)})">Delete</button>` : ''}</div></td></tr>`; }).join('')}</tbody></table></div>` : '<div class="empty">No exams yet.</div>'}</div>
    ${marksHtml}`;
}
function renderResultsPage() {
  const ids = linkedStudentIds();
  if (!ids.length) return notice('No student profile is linked to this account yet.');
  const rows = state.results.filter(r => ids.includes(Number(r.studentId))).map(r => ({ r, e: examById(r.examId), s: studentById(r.studentId) })).filter(x => x.e && x.s).sort((a, b) => String(b.e.date || '').localeCompare(String(a.e.date || '')));
  return `
    ${pageHead('My Results', 'Published exam results for your linked student(s).')}
    <div class="stats-grid">${ids.map(id => { const s = studentById(id); if (!s) return ''; const a = averageResult(id); return statCard(s.name, a == null ? '—' : a + '%', `${s.className}${s.section ? '-' + s.section : ''} · ${a == null ? 'No results' : grade(a) + ' grade'}`, 'green'); }).join('')}</div>
    <div class="card"><h2>Published Results</h2>${rows.length ? `<div class="table-wrap"><table><thead><tr><th>Student</th><th>Exam</th><th>Subject</th><th>Type</th><th>Term</th><th>Date</th><th>Score</th><th>Grade</th><th>Remarks</th></tr></thead><tbody>${rows.map(x => { const p = pct(Number(x.r.marks), Number(x.e.maxMarks) || 100); return `<tr><td><strong>${esc(x.s.name)}</strong></td><td>${esc(x.e.name)}<div class="muted">${esc(x.e.year)}</div></td><td>${esc(subjectName(x.e.subjectId))}</td><td>${esc(x.e.type)}</td><td>${esc(x.e.term)}</td><td>${esc(dateNice(x.e.date))}</td><td><strong>${esc(x.r.marks)} / ${esc(x.e.maxMarks)}</strong></td><td>${badge(x.r.grade || grade(p), x.r.grade === 'F' ? 'red' : 'green')}</td><td>${esc(x.r.remarks || '')}</td></tr>`; }).join('')}</tbody></table></div>` : '<div class="empty">No results published yet.</div>'}</div>`;
}

/* ---------- fees & payments ---------- */
function feeFields() {
  return [
    { key: 'className', label: 'Class', type: 'select', options: classNames, required: true },
    { key: 'name', label: 'Fee name', required: true, placeholder: 'e.g. Tuition' },
    { key: 'amount', label: 'Amount', type: 'number', min: 0.01, step: '0.01', required: true },
    { key: 'term', label: 'Term' },
    { key: 'year', label: 'Academic year' },
    { key: 'dueDate', label: 'Due date', type: 'date' }
  ];
}
function paymentFields() {
  return [
    { key: 'studentId', label: 'Student', type: 'select', options: studentOptions, required: true, numeric: true },
    { key: 'feeId', label: 'Fee (optional)', type: 'select', options: () => state.feeStructures.filter(f => f.year === state.settings.academicYear).map(f => ({ value: f.id, label: `${f.className} — ${f.name} (${money(f.amount)})` })), empty: 'General payment', numeric: true },
    { key: 'amount', label: 'Amount paid', type: 'number', min: 0.01, step: '0.01', required: true },
    { key: 'date', label: 'Payment date', type: 'date', required: true },
    { key: 'method', label: 'Method', type: 'select', options: PAYMENT_METHODS },
    { key: 'reference', label: 'Reference' },
    { key: 'notes', label: 'Notes' }
  ];
}
function saveFee(event) {
  event.preventDefault();
  const f = event.target;
  const rec = {
    id: ui.fees.editFeeId || nextId('feeStructures'),
    className: f.elements.className.value,
    name: (f.elements.name.value || '').trim(),
    amount: Number(f.elements.amount.value) || 0,
    term: (f.elements.term.value || '').trim(),
    year: (f.elements.year.value || '').trim() || state.settings.academicYear,
    dueDate: f.elements.dueDate.value
  };
  if (!rec.className || !rec.name || rec.amount <= 0) { toast('Class, fee name and a positive amount are required.'); return; }
  if (ui.fees.editFeeId) state.feeStructures = state.feeStructures.map(x => Number(x.id) === Number(rec.id) ? rec : x);
  else state.feeStructures.push(rec);
  logAction(ui.fees.editFeeId ? 'Fee structure updated' : 'Fee structure added', `${rec.className} — ${rec.name} (${money(rec.amount)})`);
  ui.fees.editFeeId = null;
  save(); render(); toast('Fee structure saved.');
}
function editFee(id) { ui.fees.editFeeId = Number(id); render(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
function cancelFeeEdit() { ui.fees.editFeeId = null; render(); }
function deleteFee(id) {
  if (state.payments.some(p => Number(p.feeId) === Number(id))) { toast('Payments exist for this fee structure; keep it or remove the payments first.'); return; }
  if (!confirm('Delete this fee structure?')) return;
  const f = state.feeStructures.find(x => Number(x.id) === Number(id));
  state.feeStructures = state.feeStructures.filter(x => Number(x.id) !== Number(id));
  logAction('Fee structure deleted', f ? f.name : '#' + id);
  save(); render(); toast('Fee structure deleted.');
}
function savePayment(event) {
  event.preventDefault();
  const f = event.target;
  const rec = {
    id: nextId('payments'),
    studentId: Number(f.elements.studentId.value),
    feeId: f.elements.feeId.value ? Number(f.elements.feeId.value) : null,
    amount: Number(f.elements.amount.value) || 0,
    date: f.elements.date.value || todayISO(),
    year: state.settings.academicYear,
    method: f.elements.method.value,
    reference: (f.elements.reference.value || '').trim(),
    receipt: 'RCPT-' + String(Date.now()).slice(-6),
    notes: (f.elements.notes.value || '').trim()
  };
  if (!rec.studentId || rec.amount <= 0) { toast('Choose a student and enter a positive amount.'); return; }
  state.payments.push(rec);
  logAction('Payment recorded', `${rec.receipt} · ${money(rec.amount)} for ${(studentById(rec.studentId) || {}).name || rec.studentId}`);
  save(); render(); toast('Payment recorded. Receipt: ' + rec.receipt);
}
function deletePayment(id) {
  if (!confirm('Delete this payment record?')) return;
  const p = state.payments.find(x => Number(x.id) === Number(id));
  state.payments = state.payments.filter(x => Number(x.id) !== Number(id));
  logAction('Payment deleted', p ? (p.receipt || '#' + id) : '#' + id);
  save(); render(); toast('Payment deleted.');
}
function renderFeesPage() {
  if (state.role === 'Student' || state.role === 'Parent') return renderPortalFees();
  const year = state.settings.academicYear;
  const balances = state.students.map(s => Object.assign({ student: s }, feeSummary(s, year)));
  const expected = balances.reduce((s, b) => s + b.total, 0);
  const paid = balances.reduce((s, b) => s + b.paid, 0);
  const outstanding = expected - paid;
  const editing = ui.fees.editFeeId ? state.feeStructures.find(f => Number(f.id) === Number(ui.fees.editFeeId)) : null;
  const fees = state.feeStructures.filter(f => f.year === year);
  const payments = state.payments.filter(p => p.year === year).slice().sort((a, b) => String(b.date).localeCompare(String(a.date)));
  const fFields = feeFields(), pFields = paymentFields();
  return `
    ${pageHead('Fees & Payments', `Fee structures, payments and balances · ${year}`, `<span class="badge blue">Academic year ${esc(year)}</span>`)}
    <div class="stats-grid">
      ${statCard('Expected Fees', money(expected), 'All students', 'blue')}
      ${statCard('Collected', money(paid), `${payments.length} payment(s)`, 'green')}
      ${statCard('Outstanding', money(outstanding), year, outstanding > 0 ? 'red' : 'green')}
    </div>
    <div class="grid-2">
      <div class="card"><div class="card-head"><h2>${editing ? 'Edit Fee Structure' : 'Add Fee Structure'}</h2>${editing ? '<button class="btn secondary small" onclick="cancelFeeEdit()">Cancel</button>' : ''}</div><form class="form-grid" onsubmit="saveFee(event)">${fFields.map(f => renderField(f, editing ? editing[f.key] : (f.key === 'year' ? year : (f.key === 'term' ? state.settings.term : '')))).join('')}<div class="form-actions"><button class="btn success" type="submit">${editing ? 'Update Fee' : 'Add Fee'}</button></div></form></div>
      <div class="card"><h2>Record Payment</h2><form class="form-grid" onsubmit="savePayment(event)">${pFields.map(f => renderField(f, f.key === 'date' ? todayISO() : '')).join('')}<div class="form-actions"><button class="btn" type="submit">Record Payment</button></div></form></div>
    </div>
    <div class="card"><h2>Fee Structures <span class="count">${fees.length}</span></h2>${fees.length ? `<div class="table-wrap"><table><thead><tr><th>Class</th><th>Fee</th><th>Amount</th><th>Term</th><th>Due date</th><th>Actions</th></tr></thead><tbody>${fees.map(f => `<tr><td>${esc(f.className)}</td><td><strong>${esc(f.name)}</strong></td><td>${money(f.amount)}</td><td>${esc(f.term || '—')}</td><td>${esc(dateNice(f.dueDate))}</td><td><div class="actions"><button class="btn secondary small" onclick="editFee(${Number(f.id)})">Edit</button><button class="btn danger small" onclick="deleteFee(${Number(f.id)})">Delete</button></div></td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No fee structures for this year.</div>'}</div>
    <div class="card"><h2>Student Balances <span class="count">${balances.length}</span></h2><div class="table-wrap"><table><thead><tr><th>Student</th><th>Class</th><th>Total fees</th><th>Paid</th><th>Balance</th><th>Status</th></tr></thead><tbody>${balances.map(b => `<tr><td><strong>${esc(b.student.name)}</strong><div class="muted">${esc(b.student.email || '')}</div></td><td>${esc(b.student.className || '—')}${b.student.section ? ' / ' + esc(b.student.section) : ''}</td><td>${money(b.total)}</td><td>${money(b.paid)}</td><td style="color:${b.balance > 0 ? '#dc2626' : '#16a34a'}"><strong>${money(b.balance)}</strong></td><td>${b.total <= 0 && b.paid <= 0 ? badge('No fees') : (b.balance <= 0 ? badge('Paid', 'green') : badge('Outstanding', 'red'))}</td></tr>`).join('')}</tbody></table></div></div>
    <div class="card"><h2>Payment Records <span class="count">${payments.length}</span></h2>${payments.length ? `<div class="table-wrap"><table><thead><tr><th>Receipt</th><th>Student</th><th>Fee</th><th>Amount</th><th>Date</th><th>Method</th><th>Actions</th></tr></thead><tbody>${payments.map(p => { const s = studentById(p.studentId); const f = state.feeStructures.find(x => Number(x.id) === Number(p.feeId)); return `<tr><td>${badge(p.receipt, 'purple')}</td><td><strong>${esc(s ? s.name : '—')}</strong></td><td>${esc(f ? f.name : 'General')}</td><td><strong>${money(p.amount)}</strong></td><td>${esc(dateNice(p.date))}</td><td>${esc(p.method || '—')}</td><td><button class="btn danger small" onclick="deletePayment(${Number(p.id)})">Delete</button></td></tr>`; }).join('')}</tbody></table></div>` : '<div class="empty">No payments recorded for this year.</div>'}</div>`;
}
function renderPortalFees() {
  const ids = linkedStudentIds();
  if (!ids.length) return notice('No student profile is linked to this account yet.');
  const year = state.settings.academicYear;
  const blocks = ids.map(id => {
    const s = studentById(id);
    if (!s) return '';
    const summary = feeSummary(s, year);
    const classFees = state.feeStructures.filter(f => f.className === s.className && f.year === year);
    const pays = state.payments.filter(p => Number(p.studentId) === Number(id) && p.year === year).sort((a, b) => String(b.date).localeCompare(String(a.date)));
    const pctPaid = summary.total > 0 ? Math.min(100, Math.round(summary.paid / summary.total * 100)) : 100;
    return `
      <div class="stats-grid">
        ${statCard(s.name, money(summary.total), 'Total fees for ' + year, 'blue')}
        ${statCard('Paid', money(summary.paid), pctPaid + '% paid', 'green')}
        ${statCard('Balance', money(summary.balance), year, summary.balance > 0 ? 'red' : 'green')}
      </div>
      <div class="card"><h2>Fee Structure — ${esc(s.name)}</h2>${classFees.length ? `<div class="table-wrap"><table><thead><tr><th>Fee</th><th>Term</th><th>Due date</th><th>Amount</th></tr></thead><tbody>${classFees.map(f => `<tr><td><strong>${esc(f.name)}</strong></td><td>${esc(f.term || '—')}</td><td>${esc(dateNice(f.dueDate))}</td><td>${money(f.amount)}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No fees have been set for this class yet.</div>'}<div class="bar-track" style="margin-top:10px"><div class="bar-fill ${summary.balance > 0 ? 'orange' : 'green'}" style="width:${pctPaid}%"></div></div><div class="muted">${pctPaid}% of fees paid.</div></div>
      <div class="card"><h2>Payment History — ${esc(s.name)}</h2>${pays.length ? `<div class="table-wrap"><table><thead><tr><th>Receipt</th><th>Date</th><th>Fee</th><th>Amount</th><th>Method</th></tr></thead><tbody>${pays.map(p => { const f = state.feeStructures.find(x => Number(x.id) === Number(p.feeId)); return `<tr><td>${badge(p.receipt, 'purple')}</td><td>${esc(dateNice(p.date))}</td><td>${esc(f ? f.name : 'General')}</td><td><strong>${money(p.amount)}</strong></td><td>${esc(p.method || '—')}</td></tr>`; }).join('')}</tbody></table></div>` : '<div class="empty">No payments recorded yet.</div>'}</div>`;
  }).join('');
  return `${pageHead('Fees', `Fee status for ${year}. Payments are recorded by the school administration.`)}${blocks}`;
}

/* ---------- surveys ---------- */
function saveSurvey(event) {
  event.preventDefault();
  const f = event.target.elements;
  const title = (f['title'].value || '').trim();
  const target = f['target'].value;
  if (!title) { toast('Survey title is required.'); return; }
  const questions = String(f['questions'].value || '').split('\n').map(x => x.trim()).filter(Boolean);
  const rec = {
    id: nextId('surveys'), title,
    description: (f['description'].value || '').trim(),
    target, category: (f['category'].value || '').trim() || 'General',
    active: f['active'].checked, responses: 0, total: 50, questions: questions.length ? questions : ['How would you rate this?'], taken: []
  };
  state.surveys.push(rec);
  logAction('Survey created', title); save(); render(); toast('Survey created.');
}
function toggleSurvey(id) {
  const s = state.surveys.find(x => Number(x.id) === Number(id));
  if (!s) return;
  s.active = !s.active; logAction('Survey ' + (s.active ? 'activated' : 'closed'), s.title); save(); render(); toast('Survey ' + (s.active ? 'activated' : 'closed') + '.');
}
function deleteSurvey(id) {
  if (!confirm('Delete this survey?')) return;
  const s = state.surveys.find(x => Number(x.id) === Number(id));
  state.surveys = state.surveys.filter(x => Number(x.id) !== Number(id));
  logAction('Survey deleted', s ? s.title : '#' + id); save(); render(); toast('Survey deleted.');
}
function takeSurvey(id) { ui.surveys.takeId = Number(id); render(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
function cancelSurveyTake() { ui.surveys.takeId = null; render(); }
function submitSurvey(event, id) {
  event.preventDefault();
  const s = state.surveys.find(x => Number(x.id) === Number(id));
  if (!s) return;
  s.taken = s.taken || [];
  if (s.taken.includes(currentUser().id)) { toast('You already submitted this survey.'); ui.surveys.takeId = null; render(); return; }
  s.responses = Number(s.responses || 0) + 1;
  if (s.responses > Number(s.total || 0)) s.total = s.responses;
  s.taken.push(currentUser().id);
  logAction('Survey response submitted', s.title);
  ui.surveys.takeId = null; save(); render(); toast('Response submitted. Thank you!');
}
function renderSurveysPage() {
  if (state.role === 'Admin') {
    const totalResponses = state.surveys.reduce((sum, s) => sum + Number(s.responses || 0), 0);
    const active = state.surveys.filter(s => s.active).length;
    return `
      ${pageHead('Surveys & Statistics', 'Create surveys, target roles and monitor participation.')}
      <div class="stats-grid">
        ${statCard('Total Surveys', state.surveys.length)}
        ${statCard('Active Surveys', active, 'Open for responses', 'green')}
        ${statCard('Total Responses', totalResponses, 'Across all surveys', 'purple')}
      </div>
      <div class="card"><h2>Create Survey</h2><form class="form-grid" onsubmit="saveSurvey(event)">
        <div class="field full"><label>Title</label><input name="title" required placeholder="e.g. Term 2 Teaching Quality Survey"></div>
        <div class="field full"><label>Description</label><input name="description" placeholder="Short description shown to participants"></div>
        <div class="field"><label>Target role</label><select name="target">${['All', ...ROLES].map(r => `<option${r === 'All' ? ' selected' : ''}>${r}</option>`).join('')}</select></div>
        <div class="field"><label>Category</label><input name="category" placeholder="Teaching, Community, IT..."></div>
        <div class="field full"><label>Questions (one per line)</label><textarea name="questions" placeholder="How would you rate...&#10;What should improve?"></textarea></div>
        <div class="field"><label><input type="checkbox" name="active" checked> Open for responses</label></div>
        <div class="form-actions"><button class="btn success" type="submit">Create Survey</button></div>
      </form></div>
      <div class="card"><h2>Surveys <span class="count">${state.surveys.length}</span></h2>${state.surveys.length ? `<div class="table-wrap"><table><thead><tr><th>Survey</th><th>Target</th><th>Questions</th><th>Participation</th><th>Status</th><th>Actions</th></tr></thead><tbody>${state.surveys.map(s => `<tr><td><strong>${esc(s.title)}</strong><div class="muted">${esc(s.description || '')}</div></td><td>${badge(s.target, 'purple')}</td><td>${(s.questions || []).length}</td><td style="min-width:160px">${barList([{ label: `${s.responses}/${s.total}`, value: s.responses, max: s.total || 1, color: 'purple' }])}</td><td>${badge(s.active ? 'Active' : 'Closed', s.active ? 'green' : 'amber')}</td><td><div class="actions"><button class="btn secondary small" onclick="toggleSurvey(${Number(s.id)})">${s.active ? 'Close' : 'Activate'}</button><button class="btn danger small" onclick="deleteSurvey(${Number(s.id)})">Delete</button></div></td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No surveys yet.</div>'}</div>`;
  }
  const available = state.surveys.filter(s => s.active && (s.target === 'All' || s.target === state.role));
  const takeId = ui.surveys.takeId;
  const taking = takeId ? available.find(s => Number(s.id) === Number(takeId)) : null;
  return `
    ${pageHead('Surveys', `Surveys available for ${state.role}.`)}
    ${taking ? `<div class="card"><div class="card-head"><h2>${esc(taking.title)}</h2><button class="btn secondary small" onclick="cancelSurveyTake()">Cancel</button></div><p class="muted">${esc(taking.description || '')}</p><form class="form-grid" onsubmit="submitSurvey(event, ${Number(taking.id)})">${(taking.questions || []).map((q, i) => `<div class="field full"><label>${esc(q)}</label><textarea name="q${i}" placeholder="Your answer"></textarea></div>`).join('')}<div class="form-actions"><button class="btn success" type="submit">Submit Response</button></div></form></div>` : ''}
    <div class="card"><h2>Available Surveys <span class="count">${available.length}</span></h2>${available.length ? available.map(s => { const done = (s.taken || []).includes(currentUser().id); return `<div class="survey-card"><div class="card-head"><h3 style="margin:0">${esc(s.title)}</h3>${badge(s.category || 'General', 'teal')}</div><p class="muted">${esc(s.description || '')}</p><div class="muted">${(s.questions || []).length} question(s) · ${s.responses}/${s.total} responses</div><div class="actions" style="margin-top:8px">${done ? badge('Submitted', 'green') : `<button class="btn small" onclick="takeSurvey(${Number(s.id)})">Take Survey</button>`}</div></div>`; }).join('') : '<div class="empty">No active surveys for your role.</div>'}</div>`;
}

/* ---------- messages ---------- */
function unreadMessageCount() {
  const uid = currentUser().id;
  return state.messages.filter(m => Number(m.toId) === Number(uid) && !m.read).length;
}
function sendMessage(event) {
  event.preventDefault();
  const f = event.target.elements;
  const toId = Number(f['toId'].value);
  const subject = (f['subject'].value || '').trim();
  const body = (f['body'].value || '').trim();
  if (!toId || !subject || !body) { toast('Choose a recipient and enter a subject and message.'); return; }
  const from = currentUser();
  const to = userById(toId);
  state.messages.unshift({ id: nextId('messages'), fromId: from.id, toId, subject, body, date: new Date().toISOString(), read: false });
  logAction('Message sent', `${subject} → ${to ? to.name : 'user'}`); save(); render(); toast('Message sent.');
}
function markMessageRead(id) {
  const m = state.messages.find(x => Number(x.id) === Number(id));
  if (!m) return;
  m.read = true; logAction('Message read', m.subject); save(); render();
}
function renderMessagesPage() {
  const uid = currentUser().id;
  const items = state.role === 'Admin' ? state.messages.slice() : state.messages.filter(m => Number(m.toId) === Number(uid) || Number(m.fromId) === Number(uid));
  items.sort((a, b) => String(b.date).localeCompare(String(a.date)));
  const others = state.users.filter(u => Number(u.id) !== Number(uid));
  return `
    ${pageHead('Messages', 'Internal school messaging between staff, students and parents.')}
    <div class="card"><h2>Compose Message</h2><form class="form-grid" onsubmit="sendMessage(event)">
      <div class="field"><label>To</label><select name="toId" required><option value="">Select recipient</option>${others.map(u => `<option value="${u.id}">${esc(u.name)} (${esc(u.role)})</option>`).join('')}</select></div>
      <div class="field"><label>Subject</label><input name="subject" required placeholder="Message subject"></div>
      <div class="field full"><label>Message</label><textarea name="body" required placeholder="Write your message"></textarea></div>
      <div class="form-actions"><button class="btn" type="submit">Send Message</button></div>
    </form></div>
    <div class="card"><h2>Messages <span class="count">${items.length}</span></h2>${items.length ? items.map(m => { const from = userById(m.fromId), to = userById(m.toId); const mine = Number(m.toId) === Number(uid); return `<div class="message-card" style="${mine && !m.read ? 'border-left:4px solid var(--blue)' : ''}"><div class="message-head"><strong>${esc(m.subject)}</strong><div class="actions">${mine && !m.read ? badge('Unread', 'blue') : badge(mine ? 'Inbox' : 'Sent', mine ? 'green' : 'teal')}</div></div><div class="muted">From ${esc(from ? from.name : '—')} → ${esc(to ? to.name : '—')} · ${esc(dateTimeNice(m.date))}</div><p style="margin:8px 0 0">${esc(m.body).replace(/\n/g, '<br>')}</p>${mine && !m.read ? `<div class="actions" style="margin-top:8px"><button class="btn secondary small" onclick="markMessageRead(${Number(m.id)})">Mark as read</button></div>` : ''}</div>`; }).join('') : '<div class="empty">No messages yet.</div>'}</div>`;
}

/* ---------- bulk email ---------- */
function applyBulkTemplate(id) {
  const t = state.templates.find(x => Number(x.id) === Number(id));
  if (!t) return;
  const s = document.getElementById('bulkSubject'), b = document.getElementById('bulkBody');
  if (s) s.value = t.subject || '';
  if (b) b.value = t.body || '';
}
function sendBulkEmail(event) {
  event.preventDefault();
  const f = event.target.elements;
  const audience = f['audience'].value;
  const subject = (f['subject'].value || '').trim();
  const body = (f['body'].value || '').trim();
  if (!subject || !body) { toast('Subject and message are required.'); return; }
  const recipients = audience === 'All' ? state.users.length : state.users.filter(u => u.role === audience).length;
  state.bulkEmails = state.bulkEmails || [];
  state.bulkEmails.unshift({ id: nextId('bulkEmails'), date: new Date().toISOString(), audience, subject, body, recipients });
  logAction('Bulk email sent', `${subject} → ${audience} (${recipients} recipients)`); save(); render(); toast(`Bulk email queued for ${recipients} recipient(s).`);
}
function renderBulkEmailPage() {
  if (state.role !== 'Admin') return notice('Only administrators can send bulk email.');
  const history = state.bulkEmails || [];
  return `
    ${pageHead('Bulk Email', 'Send role-targeted announcements by email using templates.')}
    <div class="card"><h2>Compose Bulk Email</h2><form class="form-grid" onsubmit="sendBulkEmail(event)">
      <div class="field"><label>Audience</label><select name="audience">${['All', ...ROLES].map(r => `<option>${r}</option>`).join('')}</select></div>
      <div class="field"><label>Template</label><select onchange="applyBulkTemplate(this.value)"><option value="">No template</option>${state.templates.map(t => `<option value="${t.id}">${esc(t.name)}</option>`).join('')}</select></div>
      <div class="field full"><label>Subject</label><input id="bulkSubject" name="subject" required></div>
      <div class="field full"><label>Message</label><textarea id="bulkBody" name="body" required></textarea></div>
      <div class="form-actions"><button class="btn" type="submit">Send Bulk Email</button></div>
    </form></div>
    <div class="card"><h2>Sent History <span class="count">${history.length}</span></h2>${history.length ? `<div class="table-wrap"><table><thead><tr><th>Date</th><th>Audience</th><th>Subject</th><th>Recipients</th></tr></thead><tbody>${history.map(h => `<tr><td>${esc(dateTimeNice(h.date))}</td><td>${badge(h.audience, 'purple')}</td><td><strong>${esc(h.subject)}</strong></td><td>${h.recipients}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No bulk emails sent yet.</div>'}</div>`;
}

/* ---------- support tickets ---------- */
function ticketBadgeCount() {
  const uid = currentUser().id;
  const list = state.role === 'Admin' ? state.tickets : state.tickets.filter(t => Number(t.requesterId) === Number(uid));
  return list.filter(t => t.status !== 'resolved').length;
}
function ticketAllowed(t) { return state.role === 'Admin' || Number(t.requesterId) === Number(currentUser().id); }
function createTicket(event) {
  event.preventDefault();
  const f = event.target.elements;
  const subject = (f['subject'].value || '').trim();
  const message = (f['message'].value || '').trim();
  const priority = f['priority'].value;
  if (!subject || !message) { toast('Subject and message are required.'); return; }
  const u = currentUser();
  state.tickets.unshift({ id: nextId('tickets'), subject, message, priority, status: 'open', requesterId: u.id, requesterName: u.name, requesterRole: state.role, createdAt: todayISO(), replies: [] });
  logAction('Ticket created', subject); save(); render(); toast('Ticket created.');
}
function viewTicket(id) { ui.tickets.ticketId = Number(id); render(); window.scrollTo({ top: 0, behavior: 'smooth' }); }
function backToTickets() { ui.tickets.ticketId = null; render(); }
function sendTicketReply(id) {
  const el = document.getElementById('ticketReply');
  const msg = el ? el.value.trim() : '';
  if (!msg) { toast('Write a reply first.'); return; }
  const t = state.tickets.find(x => Number(x.id) === Number(id));
  if (!t) return;
  t.replies = t.replies || [];
  t.replies.push({ author: currentUser().name, role: state.role, message: msg, at: todayISO() });
  logAction('Ticket reply', `${t.subject}`); save(); render(); toast('Reply added.');
}
function updateTicketStatus(id) {
  const sel = document.getElementById('ticketStatus');
  const t = state.tickets.find(x => Number(x.id) === Number(id));
  if (!t || !sel) return;
  t.status = sel.value; logAction('Ticket status changed', `${t.subject} → ${t.status}`); save(); render(); toast('Ticket status updated.');
}
function deleteTicket(id) {
  if (!confirm('Delete this ticket?')) return;
  const t = state.tickets.find(x => Number(x.id) === Number(id));
  state.tickets = state.tickets.filter(x => Number(x.id) !== Number(id));
  if (Number(ui.tickets.ticketId) === Number(id)) ui.tickets.ticketId = null;
  logAction('Ticket deleted', t ? t.subject : '#' + id); save(); render(); toast('Ticket deleted.');
}
function renderTicketsPage() {
  if (ui.tickets.ticketId) {
    const t = state.tickets.find(x => Number(x.id) === Number(ui.tickets.ticketId));
    if (!t || !ticketAllowed(t)) { ui.tickets.ticketId = null; return renderTicketsPage(); }
    const statusColor = t.status === 'resolved' ? 'green' : t.status === 'open' ? 'blue' : 'amber';
    return `
      ${pageHead('Ticket #' + t.id, t.subject, `<button class="btn secondary small" onclick="backToTickets()">← Back to tickets</button>`)}
      <div class="card">
        <div class="ticket-head"><h2 style="margin:0">${esc(t.subject)}</h2><div class="actions">${badge(t.priority + ' priority', t.priority === 'High' || t.priority === 'Urgent' ? 'red' : t.priority === 'Medium' ? 'amber' : 'green')}${badge(t.status.replace('_', ' '), statusColor)}</div></div>
        <div class="muted">Requester: ${esc(t.requesterName)} (${esc(t.requesterRole)}) · Created ${esc(dateNice(t.createdAt))}</div>
        <p style="margin:12px 0">${esc(t.message).replace(/\n/g, '<br>')}</p>
        ${(t.replies || []).map(r => `<div class="reply ${r.role === 'Admin' ? 'admin' : ''}"><strong>${esc(r.author)}</strong> <span class="muted">(${esc(r.role)} · ${esc(dateNice(r.at))})</span><div>${esc(r.message).replace(/\n/g, '<br>')}</div></div>`).join('')}
        <div class="field full" style="margin-top:12px"><label>Add a reply</label><textarea id="ticketReply" placeholder="Write a reply..."></textarea></div>
        <div class="actions" style="margin-top:8px"><button class="btn" onclick="sendTicketReply(${Number(t.id)})">Send Reply</button>${state.role === 'Admin' ? `<select id="ticketStatus" style="max-width:170px">${TICKET_STATUSES.map(s => `<option value="${s}"${s === t.status ? ' selected' : ''}>${s.replace('_', ' ')}</option>`).join('')}</select><button class="btn secondary" onclick="updateTicketStatus(${Number(t.id)})">Update Status</button>` : ''}<button class="btn danger" onclick="deleteTicket(${Number(t.id)})">Delete Ticket</button></div>
      </div>`;
  }
  const uid = currentUser().id;
  const list = (state.role === 'Admin' ? state.tickets : state.tickets.filter(t => Number(t.requesterId) === Number(uid))).slice().sort((a, b) => String(b.createdAt).localeCompare(String(a.createdAt)));
  return `
    ${pageHead('Support Tickets', 'Helpdesk tickets for students, parents, teachers and staff.')}
    <div class="card"><h2>New Ticket</h2><form class="form-grid" onsubmit="createTicket(event)">
      <div class="field"><label>Subject</label><input name="subject" required placeholder="Short summary"></div>
      <div class="field"><label>Priority</label><select name="priority">${TICKET_PRIORITIES.map(p => `<option${p === 'Medium' ? ' selected' : ''}>${p}</option>`).join('')}</select></div>
      <div class="field full"><label>Describe the issue</label><textarea name="message" required placeholder="Describe what you need help with"></textarea></div>
      <div class="form-actions"><button class="btn" type="submit">Create Ticket</button></div>
    </form></div>
    <div class="card"><h2>My Tickets <span class="count">${list.length}</span></h2>${list.length ? `<div class="table-wrap"><table><thead><tr><th>Subject</th><th>Requester</th><th>Priority</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead><tbody>${list.map(t => `<tr><td><strong>${esc(t.subject)}</strong><div class="muted">${esc((t.message || '').slice(0, 90))}${(t.message || '').length > 90 ? '…' : ''}</div></td><td>${esc(t.requesterName)}<div class="muted">${esc(t.requesterRole)}</div></td><td>${badge(t.priority, t.priority === 'High' || t.priority === 'Urgent' ? 'red' : t.priority === 'Medium' ? 'amber' : 'green')}</td><td>${badge(t.status.replace('_', ' '), t.status === 'resolved' ? 'green' : t.status === 'open' ? 'blue' : 'amber')}</td><td>${esc(dateNice(t.createdAt))}</td><td><button class="btn secondary small" onclick="viewTicket(${Number(t.id)})">View</button></td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No tickets yet.</div>'}</div>`;
}

/* ---------- feedback ---------- */
function submitFeedback(event) {
  event.preventDefault();
  const f = event.target.elements;
  const subject = (f['subject'].value || '').trim();
  const message = (f['message'].value || '').trim();
  const rating = Number(f['rating'].value) || 0;
  if (!subject || !message) { toast('Subject and message are required.'); return; }
  const u = currentUser();
  state.feedback.unshift({ id: nextId('feedback'), fromName: u.name, fromRole: state.role, userId: u.id, subject, message, rating, status: 'open', reply: '', createdAt: todayISO() });
  logAction('Feedback submitted', subject); save(); render(); toast('Feedback submitted. Thank you!');
}
function submitFeedbackReply(id) {
  const el = document.getElementById('fb-reply-' + id);
  const msg = el ? el.value.trim() : '';
  if (!msg) { toast('Write a reply first.'); return; }
  const fb = state.feedback.find(x => Number(x.id) === Number(id));
  if (!fb) return;
  fb.reply = msg; fb.status = 'resolved';
  logAction('Feedback replied', fb.subject); save(); render(); toast('Reply saved.');
}
function deleteFeedback(id) {
  if (!confirm('Delete this feedback?')) return;
  state.feedback = state.feedback.filter(x => Number(x.id) !== Number(id));
  logAction('Feedback deleted', '#' + id); save(); render(); toast('Feedback deleted.');
}
function renderFeedbackPage() {
  if (state.role === 'Admin') {
    const list = state.feedback.slice().sort((a, b) => String(b.createdAt).localeCompare(String(a.createdAt)));
    return `
      ${pageHead('Feedback Management', 'Review feedback, reply to submissions and track resolution.')}
      <div class="stats-grid">
        ${statCard('Total Feedback', state.feedback.length)}
        ${statCard('Open', state.feedback.filter(f => f.status !== 'resolved').length, 'Awaiting review', 'amber')}
        ${statCard('Resolved', state.feedback.filter(f => f.status === 'resolved').length, 'Replied', 'green')}
      </div>
      ${list.length ? list.map(fb => `<div class="card"><div class="ticket-head"><h2 style="margin:0">${esc(fb.subject)}</h2><div class="actions">${badge(fb.fromRole, 'teal')}${badge(fb.status === 'resolved' ? 'Resolved' : 'Open', fb.status === 'resolved' ? 'green' : 'amber')}</div></div><div class="muted">${esc(fb.fromName)} · ${esc(dateNice(fb.createdAt))} · Rating ${'★'.repeat(Number(fb.rating) || 0)}${'☆'.repeat(5 - (Number(fb.rating) || 0))}</div><p style="margin:8px 0">${esc(fb.message).replace(/\n/g, '<br>')}</p>${fb.reply ? `<div class="reply admin"><strong>Admin reply:</strong> ${esc(fb.reply)}</div>` : ''}<div class="field full" style="margin-top:10px"><label>Reply</label><input id="fb-reply-${fb.id}" value="${esc(fb.reply || '')}" placeholder="Write a reply..."></div><div class="actions" style="margin-top:6px"><button class="btn small" onclick="submitFeedbackReply(${Number(fb.id)})">Save Reply</button><button class="btn danger small" onclick="deleteFeedback(${Number(fb.id)})">Delete</button></div></div>`).join('') : '<div class="card"><div class="empty">No feedback yet.</div></div>'}`;
  }
  const u = currentUser();
  const mine = state.feedback.filter(f => Number(f.userId) === Number(u.id));
  return `
    ${pageHead('Feedback', 'Share feedback with the school administration.')}
    <div class="card"><h2>Submit Feedback</h2><form class="form-grid" onsubmit="submitFeedback(event)">
      <div class="field"><label>Subject</label><input name="subject" required placeholder="Short subject"></div>
      <div class="field"><label>Rating</label><select name="rating">${[5, 4, 3, 2, 1].map(n => `<option value="${n}"${n === 5 ? ' selected' : ''}>${'★'.repeat(n)} (${n}/5)</option>`).join('')}</select></div>
      <div class="field full"><label>Message</label><textarea name="message" required placeholder="Tell us what you think"></textarea></div>
      <div class="form-actions"><button class="btn" type="submit">Submit Feedback</button></div>
    </form></div>
    <div class="card"><h2>My Feedback <span class="count">${mine.length}</span></h2>${mine.length ? mine.map(fb => `<div class="ticket-card"><div class="ticket-head"><strong>${esc(fb.subject)}</strong>${badge(fb.status === 'resolved' ? 'Resolved' : 'Open', fb.status === 'resolved' ? 'green' : 'amber')}</div><div class="muted">${esc(dateNice(fb.createdAt))} · Rating ${'★'.repeat(Number(fb.rating) || 0)}${'☆'.repeat(5 - (Number(fb.rating) || 0))}</div><p style="margin:6px 0">${esc(fb.message).replace(/\n/g, '<br>')}</p>${fb.reply ? `<div class="reply admin"><strong>Admin reply:</strong> ${esc(fb.reply)}</div>` : ''}</div>`).join('') : '<div class="empty">No feedback submitted yet.</div>'}</div>`;
}

/* ---------- reports ---------- */
function renderReportsPage() {
  if (state.role === 'Student' || state.role === 'Parent') {
    const ids = linkedStudentIds();
    if (!ids.length) return notice('No student profile is linked to this account yet.');
    return `${pageHead('My Reports', 'Personal academic and fee summary.')}
      <div class="stats-grid">${ids.map(id => { const s = studentById(id); if (!s) return ''; const a = averageResult(id), f = feeSummary(s, state.settings.academicYear); return statCard(s.name, (a == null ? '—' : a + '%') + ' avg', `Attendance ${attendanceRate(id)}% · Balance ${money(f.balance)}`, 'blue'); }).join('')}</div>
      ${renderResultsPage().replace(/^[\s\S]*?<div class="card">/, '<div class="card">')}`;
  }
  const scopeClasses = state.role === 'Admin' ? classNames() : teacherClassNames();
  const students = state.students.filter(s => scopeClasses.includes(s.className));
  const att = state.attendance.filter(a => scopeClasses.includes(a.className));
  const attCounts = { present: 0, absent: 0, late: 0, excused: 0 };
  att.forEach(a => { if (attCounts[a.status] != null) attCounts[a.status]++; });
  const year = state.settings.academicYear;
  let expected = 0, paid = 0;
  students.forEach(s => { const f = feeSummary(s, year); expected += f.total; paid += f.paid; });
  const classCountRows = state.classes.filter(c => scopeClasses.includes(c.name)).map(c => ({ label: c.name, value: state.students.filter(s => s.className === c.name).length, color: 'blue' }));
  const maxClassCount = Math.max(1, ...classCountRows.map(row => row.value));
  const classBars = classCountRows.map(row => ({ ...row, max: maxClassCount }));
  const scopeSubjectIds = state.role === 'Admin' ? null : new Set(state.subjects.filter(s => Number(s.teacherId) === Number((currentTeacher() || {}).id)).map(s => Number(s.id)));
  const reportExamMap = new Map(state.exams.map(e => [Number(e.id), e]));
  const subjectStats = new Map();
  state.results.forEach(r => {
    const exam = reportExamMap.get(Number(r.examId));
    if (!exam || !scopeClasses.includes(exam.className)) return;
    if (scopeSubjectIds && !scopeSubjectIds.has(Number(exam.subjectId))) return;
    const key = Number(exam.subjectId);
    const entry = subjectStats.get(key) || { sum: 0, count: 0 };
    entry.sum += Number(r.marks) / (Number(exam.maxMarks) || 100) * 100;
    entry.count++;
    subjectStats.set(key, entry);
  });
  const examBars = [...subjectStats.entries()].map(([subjectId, entry]) => {
    const avg = Math.round(entry.sum / entry.count);
    return { label: subjectName(subjectId), value: avg, max: 100, display: avg + '% · ' + entry.count + ' marks', color: 'purple' };
  }).sort((a, b) => b.value - a.value);
  const surveyBars = state.surveys.filter(s => s.active).map(s => ({ label: s.title, value: s.responses, max: s.total || 1, display: `${s.responses}/${s.total}`, color: 'teal' }));
  const ticketCounts = TICKET_STATUSES.map(st => ({ label: st.replace('_', ' '), value: state.tickets.filter(t => t.status === st).length, max: Math.max(1, state.tickets.length), color: st === 'resolved' ? 'green' : st === 'open' ? 'blue' : 'amber' }));
  const totalAtt = att.length || 1;
  const quick = `<button class="btn secondary small" onclick="exportCsvResource('students')">⬇ Students CSV</button>`;
  return `
    ${pageHead('Reports & Analytics', 'Academic, attendance, fee and CRM summary.', quick)}
    <div class="stats-grid">
      ${statCard('Students', students.length, 'In scope', 'blue')}
      ${statCard('Teachers', state.teachers.length, 'Teaching staff', 'green')}
      ${statCard('Classes', scopeClasses.length, 'In scope', 'purple')}
      ${statCard('Attendance Rate', pct(attCounts.present + attCounts.late + attCounts.excused, totalAtt) + '%', `${att.length} records`, 'teal')}
      ${statCard('Fees Collected', money(paid), `Outstanding ${money(expected - paid)}`, 'amber')}
      ${statCard('Open Tickets', state.tickets.filter(t => t.status !== 'resolved').length, `${state.tickets.length} total`, 'red')}
    </div>
    <div class="grid-2">
      <div class="card"><h2>Students per class</h2>${barList(classBars)}</div>
      <div class="card"><h2>Attendance distribution</h2>${barList(ATT_STATUSES.map(st => ({ label: st, value: attCounts[st], max: totalAtt, display: attCounts[st], color: st === 'present' ? 'green' : st === 'absent' ? 'red' : st === 'late' ? 'amber' : 'blue' })))}</div>
    </div>
    <div class="grid-2">
      <div class="card"><h2>Fee collection</h2>${barList([{ label: 'Collected', value: paid, max: expected || 1, display: money(paid), color: 'green' }, { label: 'Outstanding', value: Math.max(0, expected - paid), max: expected || 1, display: money(Math.max(0, expected - paid)), color: 'red' }])}<div class="muted">Academic year ${esc(year)}</div></div>
      <div class="card"><h2>Exam averages by subject</h2>${barList(examBars)}<div class="muted">Average percentage across all published exams in scope.</div></div>
    </div>
    <div class="grid-2">
      <div class="card"><h2>Survey participation</h2>${barList(surveyBars)}</div>
      <div class="card"><h2>Ticket status</h2>${barList(ticketCounts)}</div>
    </div>`;
}

/* ---------- administration ---------- */
function clearAudit() { if (!confirm('Clear the demo audit trail?')) return; state.audit = []; logAction('Audit trail cleared', ''); save(); render(); toast('Audit trail cleared.'); }
function renderAuditPage() {
  if (state.role !== 'Admin') return notice('Only administrators can view the audit trail.');
  return `${pageHead('Audit Trail', 'Recent actions performed in this demo workspace.', `<button class="btn danger small" onclick="clearAudit()">Clear audit trail</button>`)}
    <div class="card"><h2>Activity Log <span class="count">${state.audit.length}</span></h2><div class="table-wrap"><table><thead><tr><th>Time</th><th>User</th><th>Role</th><th>Action</th><th>Detail</th></tr></thead><tbody>${state.audit.slice(0, 200).map(a => `<tr><td class="muted">${esc(dateTimeNice(a.time))}</td><td><strong>${esc(a.user)}</strong></td><td>${badge(a.role, 'purple')}</td><td>${esc(a.action)}</td><td class="muted">${esc(a.detail || '')}</td></tr>`).join('') || '<tr><td colspan="5" class="empty">No activity yet.</td></tr>'}</tbody></table></div></div>`;
}
function downloadBackup() {
  const text = document.getElementById('backupJson') ? document.getElementById('backupJson').value : JSON.stringify(state, null, 2);
  const blob = new Blob([text], { type: 'application/json' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a'); a.href = url; a.download = 'school-crm-demo-backup.json'; a.click();
  URL.revokeObjectURL(url); toast('Backup downloaded.');
}
function importBackup() {
  const el = document.getElementById('backupJson');
  if (!el) return;
  try {
    const obj = JSON.parse(el.value);
    if (!obj || typeof obj !== 'object' || !Array.isArray(obj.students) || !Array.isArray(obj.users)) throw new Error('Invalid backup');
    obj.__v = 2; obj.role = obj.role || 'Admin'; obj.tab = obj.tab || 'dashboard';
    const migration = migrateStateIfNeeded(obj);
    state = migration.state;
    ensureStateShape();
    cancelUpdateSimulation();
    ui.reportCards = { studentId: null, year: '', term: '', termSet: false };
    save(); render(); toast(migration.migrated ? 'Legacy backup upgraded to the full showcase dataset.' : 'Demo data imported.');
  } catch (e) { toast('That is not a valid demo backup.'); }
}
function resetDemo() {
  if (!confirm('Reset all demo data to the original sample dataset?')) return;
  localStorage.removeItem(STORAGE_KEY);
  resetUpdatePromptSeen();
  cancelUpdateSimulation();
  state = seedState();
  ensureStateShape();
  Object.keys(editState).forEach(k => delete editState[k]);
  ui.attendance = { className: '', section: '', date: todayISO() }; ui.exams.examId = null; ui.tickets.ticketId = null; ui.surveys.takeId = null; ui.fees.editFeeId = null;
  ui.reportCards = { studentId: null, year: '', term: '', termSet: false };
  save(); render(); toast('Demo reset.');
}
function renderBackupPage() {
  if (state.role !== 'Admin') return notice('Only administrators can manage backups.');
  return `${pageHead('Backup & Restore', 'Download or import the demo dataset as JSON.')}
    <div class="card"><h2>Demo Dataset JSON</h2><textarea id="backupJson" style="min-height:260px;font-family:ui-monospace,monospace;font-size:12px">${esc(JSON.stringify(state, null, 2))}</textarea><div class="actions" style="margin-top:10px"><button class="btn" onclick="downloadBackup()">⬇ Download JSON</button><button class="btn secondary" onclick="importBackup()">⬆ Import JSON</button><button class="btn danger" onclick="resetDemo()">↺ Reset Demo</button></div><div class="hint" style="margin-top:8px">The production PHP app supports ZIP/SQL backups and restores through its Backup & Restore module.</div></div>`;
}
function saveSettings(event) {
  event.preventDefault();
  const f = event.target.elements;
  state.settings.siteName = (f['siteName'].value || '').trim() || 'School CRM';
  state.settings.academicYear = (f['academicYear'].value || '').trim();
  state.settings.term = (f['term'].value || '').trim();
  state.settings.currency = (f['currency'].value || '').trim() || 'ETB';
  state.settings.email = (f['email'].value || '').trim();
  state.settings.enableSurveys = f['enableSurveys'].checked;
  state.settings.enableNotifications = f['enableNotifications'].checked;
  state.settings.enableChat = f['enableChat'].checked;
  logAction('Settings updated', 'General settings changed'); save(); render(); toast('Settings saved.');
}
function renderSettingsPage() {
  if (state.role !== 'Admin') return notice('Only administrators can change settings.');
  const s = state.settings;
  return `${pageHead('Settings', 'General school settings and feature switches.')}
    <div class="card"><h2>General Settings</h2><form class="form-grid" onsubmit="saveSettings(event)">
      <div class="field"><label>School name</label><input name="siteName" value="${esc(s.siteName)}"></div>
      <div class="field"><label>Academic year</label><input name="academicYear" value="${esc(s.academicYear)}"></div>
      <div class="field"><label>Current term</label><input name="term" value="${esc(s.term)}"></div>
      <div class="field"><label>Currency</label><input name="currency" value="${esc(s.currency)}"></div>
      <div class="field"><label>School email</label><input name="email" type="email" value="${esc(s.email)}"></div>
      <div class="field"><label><input type="checkbox" name="enableSurveys"${s.enableSurveys ? ' checked' : ''}> Enable surveys</label></div>
      <div class="field"><label><input type="checkbox" name="enableNotifications"${s.enableNotifications ? ' checked' : ''}> Enable notifications</label></div>
      <div class="field"><label><input type="checkbox" name="enableChat"${s.enableChat ? ' checked' : ''}> Enable chat/messaging</label></div>
      <div class="form-actions"><button class="btn" type="submit">Save Settings</button></div>
    </form></div>
    <div class="card"><h2>Production Configuration</h2><p class="muted">In the PHP + MySQL deployment, database credentials and debug mode are configured with environment variables: <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code> and <code>APP_DEBUG</code>.</p></div>`;
}
function saveProfile(event) {
  event.preventDefault();
  const f = event.target.elements;
  const u = currentUser();
  const user = state.users.find(x => Number(x.id) === Number(u.id));
  if (!user) return;
  user.name = (f['name'].value || '').trim() || user.name;
  user.email = (f['email'].value || '').trim();
  user.dept = (f['dept'].value || '').trim();
  logAction('Profile updated', user.name); save(); render(); toast('Profile saved.');
}
function renderProfilePage() {
  const u = currentUser();
  const ids = linkedStudentIds();
  return `${pageHead('My Profile', `${state.role} account`)}
    <div class="card"><h2>Profile</h2><form class="form-grid" onsubmit="saveProfile(event)">
      <div class="field"><label>Full name</label><input name="name" value="${esc(u.name)}"></div>
      <div class="field"><label>Email</label><input name="email" type="email" value="${esc(u.email || '')}"></div>
      <div class="field"><label>Role</label><input value="${esc(state.role)}" disabled></div>
      <div class="field"><label>Department / Class</label><input name="dept" value="${esc(u.dept || '')}"></div>
      <div class="form-actions"><button class="btn" type="submit">Save Profile</button></div>
    </form></div>
    ${ids.length ? `<div class="card"><h2>Linked Students</h2><div class="chips">${ids.map(id => { const s = studentById(id); return s ? `<span class="chip">${esc(s.name)} · ${esc(s.className)}${s.section ? '-' + esc(s.section) : ''}</span>` : ''; }).join('')}</div></div>` : ''}`;
}

/* ---------- about / screenshots ---------- */
function renderScreenshotsPage() {
  const shots = [
    ['admin-dashboard.png', 'Admin Dashboard & Analytics'],
    ['survey-builder.png', 'Drag-and-Drop Survey Builder'],
    ['survey-statistics.png', 'Survey Participation Statistics'],
    ['admin-user-mgmt.png', 'User Management'],
    ['admin-messaging.png', 'Internal School Messaging'],
    ['admin-announcements.png', 'School Announcements'],
    ['admin-bulk email.png', 'Bulk Email Tool'],
    ['admin-feedback-mgmt.png', 'Feedback Management'],
    ['admin-survey-response.png', 'Survey Responses'],
    ['login.png', 'Login Portal']
  ];
  return `${pageHead('Real UI Screenshots', 'Screenshots from the full PHP + MySQL production application.')}
    <div class="shots-grid">${shots.map(([file, cap]) => `<div class="shot-card"><img src="Screenshots/${encodeURI(file)}" alt="${esc(cap)}" loading="lazy"><div class="shot-cap">${esc(cap)}</div></div>`).join('')}</div>`;
}
function renderDeployPage() {
  return `${pageHead('Host School CRM for Your School', 'The GitHub Pages preview is static; the full system runs on PHP 8.2 + MySQL/MariaDB.')}
    <div class="grid-2">
      <div class="card"><h2>What the full app adds</h2><ul class="checklist"><li>MySQL persistence for every module</li><li>PHPMailer bulk email & OAuth login</li><li>Server-side sessions, CSRF protection and role checks</li><li>Real file uploads, PDF/CSV reports and backups</li><li>Teacher/student/parent portals and attendance/exam/fee records</li></ul></div>
      <div class="card"><h2>Managed hosting</h2><p>Need School CRM installed on your school's own domain or subdomain with onboarding, custom branding and automated backups?</p><p><strong>Adugna Gizaw</strong><br><a href="mailto:gizawadugna@gmail.com">gizawadugna@gmail.com</a></p><p><a class="btn" href="https://github.com/addex12/School-CRM" target="_blank" rel="noopener">View GitHub Repository</a></p></div>
    </div>
    <div class="card"><h2>Deploy steps</h2><ol class="checklist"><li>Clone <code>addex12/School-CRM</code> and install PHP dependencies with <code>composer install</code>.</li><li>Create a MySQL/MariaDB database and import <code>db.sql</code>.</li><li>Run the migration <code>database/migrations/20270101_academic_crm_modules.sql</code> on existing installations.</li><li>Set <code>DB_HOST</code>, <code>DB_NAME</code>, <code>DB_USER</code> and <code>DB_PASS</code> environment variables.</li><li>Point your web server document root at the repository and sign in.</li></ol></div>`;
}

/* ---------- report cards ---------- */
function round1(value) { return Math.round(Number(value) * 10) / 10; }
function averageOf(list) { if (!list || !list.length) return null; return list.reduce((sum, value) => sum + Number(value || 0), 0) / list.length; }
function fmtPct(value) { return value == null || isNaN(value) ? '—' : round1(value) + '%'; }
function gradeTone(value) { if (value == null || isNaN(value)) return 'blue'; if (value >= 80) return 'green'; if (value >= 70) return 'blue'; if (value >= 60) return 'amber'; return 'red'; }
function ordinal(value) {
  const n = Number(value) || 0, mod100 = n % 100, mod10 = n % 10;
  if (mod100 >= 11 && mod100 <= 13) return n + 'th';
  if (mod10 === 1) return n + 'st';
  if (mod10 === 2) return n + 'nd';
  if (mod10 === 3) return n + 'rd';
  return n + 'th';
}
function truncateText(text, max) { const value = String(text == null ? '' : text); return value.length > max ? value.slice(0, Math.max(1, max - 1)).trimEnd() + '…' : value; }
function examPercent(result, exam) { const max = Number(exam && exam.maxMarks) || 100; return max ? round1(Number(result.marks) / max * 100) : 0; }
function academicYearRange(year) {
  const match = String(year || '').match(/^(\d{4})\D+(\d{4})$/);
  if (!match) return null;
  return { start: match[1] + '-09-01', end: match[2] + '-08-31' };
}
function reportYears() {
  const years = [...new Set(state.exams.map(e => e.year).filter(Boolean))];
  if (state.settings.academicYear && !years.includes(state.settings.academicYear)) years.push(state.settings.academicYear);
  if (!years.length) years.push('');
  return years.sort((a, b) => String(b).localeCompare(String(a)));
}
function reportTermsFor(year) {
  const terms = [...new Set(state.exams.filter(e => e.year === year && e.term).map(e => e.term))];
  if (!terms.length && state.settings.term) terms.push(state.settings.term);
  return terms;
}
function reportScopeStudents() {
  if (state.role === 'Admin') return state.students.slice();
  if (state.role === 'Teacher') { const allowed = teacherClassNames(); return state.students.filter(s => allowed.includes(s.className)); }
  return linkedStudentIds().map(id => studentById(id)).filter(Boolean);
}
function reportContext() {
  const students = reportScopeStudents();
  if (!students.length) return { students: [], student: null, years: [], year: '', terms: [], term: '' };
  const years = reportYears();
  let year = ui.reportCards.year;
  if (!years.includes(year)) year = years.includes(state.settings.academicYear) ? state.settings.academicYear : years[0];
  const terms = reportTermsFor(year);
  let term;
  if (!ui.reportCards.termSet) term = terms.includes(state.settings.term) ? state.settings.term : '';
  else term = ui.reportCards.term === '' || terms.includes(ui.reportCards.term) ? ui.reportCards.term : (terms.includes(state.settings.term) ? state.settings.term : '');
  let student = studentById(ui.reportCards.studentId);
  if (!student || !students.some(s => Number(s.id) === Number(student.id))) student = students[0];
  ui.reportCards.studentId = student.id;
  ui.reportCards.year = year;
  ui.reportCards.term = term;
  return { students, student, years, year, terms, term };
}
function cohortResultsForExam(exam) {
  const ids = new Set(state.students.filter(s => s.className === exam.className && (!exam.section || s.section === exam.section)).map(s => Number(s.id)));
  return state.results.filter(r => Number(r.examId) === Number(exam.id) && ids.has(Number(r.studentId))).map(r => ({ result: r, pct: examPercent(r, exam) }));
}
function reportStanding(avg) {
  if (avg == null) return { label: 'Awaiting results', color: 'amber' };
  if (avg >= 80) return { label: 'Excellent', color: 'green' };
  if (avg >= 70) return { label: 'On track', color: 'blue' };
  if (avg >= 60) return { label: 'Needs support', color: 'amber' };
  return { label: 'At risk', color: 'red' };
}
function reportPeriodLabel(year, term) { return [year, term || 'All terms'].filter(Boolean).join(' · ') || 'Selected period'; }
function reportDeltaText(studentAvg, classAvgValue) {
  if (studentAvg == null || classAvgValue == null) return 'no class average available';
  const diff = round1(studentAvg - classAvgValue);
  if (Math.abs(diff) < 1) return 'in line with the class average of ' + fmtPct(classAvgValue);
  return (diff > 0 ? diff + ' pts above' : Math.abs(diff) + ' pts below') + ' the class average of ' + fmtPct(classAvgValue);
}
function reportDeltaChip(studentAvg, classAvgValue) {
  if (studentAvg == null || classAvgValue == null) return { text: 'No class average', cls: 'same' };
  const diff = round1(studentAvg - classAvgValue);
  if (Math.abs(diff) < 1) return { text: 'In line with class avg', cls: 'same' };
  return { text: (diff > 0 ? '+' : '') + diff + ' pts vs class avg', cls: diff > 0 ? 'up' : 'down' };
}
function reportData(student, year, term) {
  const scopeExams = state.exams.filter(e => e.className === student.className && (!e.section || e.section === student.section) && (!year || e.year === year) && (!term || e.term === term));
  const scopeExamIds = new Set(scopeExams.map(e => Number(e.id)));
  const rows = state.results
    .filter(r => Number(r.studentId) === Number(student.id) && scopeExamIds.has(Number(r.examId)))
    .map(r => {
      const exam = examById(r.examId);
      const cohort = cohortResultsForExam(exam);
      return { result: r, exam, pct: examPercent(r, exam), classAvg: averageOf(cohort.map(item => item.pct)), cohortSize: cohort.length };
    })
    .sort((a, b) => String((a.exam || {}).date || '').localeCompare(String((b.exam || {}).date || '')) || Number(a.exam.id) - Number(b.exam.id));
  const overall = averageOf(rows.map(row => row.pct));
  const termMap = new Map();
  rows.forEach(row => {
    const termLabel = row.exam.term || 'Other';
    const entry = termMap.get(termLabel) || { term: termLabel, sum: 0, count: 0 };
    entry.sum += row.pct;
    entry.count++;
    termMap.set(termLabel, entry);
  });
  const termAverages = [...termMap.values()].map(entry => ({ term: entry.term, avg: round1(entry.sum / entry.count), count: entry.count }));
  const trendDelta = termAverages.length >= 2 ? round1(termAverages[termAverages.length - 1].avg - termAverages[0].avg) : null;
  const trend = trendDelta == null ? null : { delta: trendDelta, label: trendDelta >= 2 ? 'Improving' : trendDelta <= -2 ? 'Declining' : 'Steady', from: termAverages[0], to: termAverages[termAverages.length - 1] };
  const classStudents = state.students.filter(s => s.className === student.className);
  const classExamIds = new Set(state.exams.filter(e => e.className === student.className && (!year || e.year === year) && (!term || e.term === term)).map(e => Number(e.id)));
  const peers = classStudents.map(s => {
    const marks = state.results.filter(r => Number(r.studentId) === Number(s.id) && classExamIds.has(Number(r.examId))).map(r => examPercent(r, examById(r.examId)));
    return { student: s, avg: averageOf(marks), count: marks.length };
  });
  const assessedPeers = peers.filter(p => p.avg != null);
  const classAverage = averageOf(assessedPeers.map(p => p.avg));
  const rank = overall == null ? null : 1 + assessedPeers.filter(p => p.avg > overall + 0.0001).length;
  const classSubjects = state.subjects.filter(s => (s.classes || []).includes(student.className));
  const assessedSubjectIds = new Set(rows.map(row => Number(row.exam.subjectId)));
  const subjectIds = new Set([...classSubjects.map(s => Number(s.id)), ...assessedSubjectIds]);
  const subjectRows = [...subjectIds].map(id => subjectById(id)).filter(Boolean).map(subject => {
    const subjectMarks = rows.filter(row => Number(row.exam.subjectId) === Number(subject.id));
    const avg = averageOf(subjectMarks.map(row => row.pct));
    const cohortValues = [];
    subjectMarks.forEach(row => cohortResultsForExam(row.exam).forEach(item => cohortValues.push(item.pct)));
    return { subject, rows: subjectMarks, avg, classAvg: averageOf(cohortValues), examCount: subjectMarks.length };
  });
  subjectRows.sort((a, b) => {
    if (a.avg == null && b.avg == null) return a.subject.name.localeCompare(b.subject.name);
    if (a.avg == null) return 1;
    if (b.avg == null) return -1;
    return b.avg - a.avg || a.subject.name.localeCompare(b.subject.name);
  });
  const assessedSubjects = subjectRows.filter(row => row.avg != null);
  const unassessedSubjects = subjectRows.filter(row => row.avg == null);
  const range = academicYearRange(year);
  const studentAttendance = state.attendance.filter(a => Number(a.studentId) === Number(student.id));
  const attendance = range ? studentAttendance.filter(a => String(a.date || '') >= range.start && String(a.date || '') <= range.end) : studentAttendance;
  const attCounts = { present: 0, absent: 0, late: 0, excused: 0 };
  attendance.forEach(a => { if (attCounts[a.status] != null) attCounts[a.status]++; });
  const attTotal = attendance.length;
  const attRate = attTotal ? round1((attCounts.present + attCounts.late + attCounts.excused) / attTotal * 100) : null;
  const attRows = attendance.slice().sort((a, b) => String(b.date || '').localeCompare(String(a.date || ''))).slice(0, 6);
  const strengths = assessedSubjects.filter(row => row.avg >= 80 || (row.classAvg != null && row.avg >= row.classAvg + 5)).sort((a, b) => b.avg - a.avg).slice(0, 3);
  const focus = assessedSubjects.filter(row => row.avg < 70 || (row.classAvg != null && row.avg <= row.classAvg - 5)).sort((a, b) => a.avg - b.avg).slice(0, 3);
  return {
    student, year, term, rows, overall, classAverage, rank, classSize: classStudents.length, assessedCount: assessedPeers.length,
    subjectRows, assessedSubjects, unassessedSubjects, attCounts, attTotal, attRate, attRows, strengths, focus,
    termAverages, trend, standing: reportStanding(overall)
  };
}
function subjectRowHtml(row) {
  const tone = gradeTone(row.avg);
  const chip = reportDeltaChip(row.avg, row.classAvg);
  const studentWidth = Math.max(3, Math.min(100, row.avg));
  const classWidth = row.classAvg == null ? 0 : Math.max(3, Math.min(100, row.classAvg));
  return `<div class="rc-subject" data-subject="${esc(row.subject.name)}">
    <div class="rc-subject-head">
      <div><span class="rc-subject-name">${esc(row.subject.name)}</span> <span class="rc-subject-meta">${row.examCount} exam${row.examCount === 1 ? '' : 's'}</span></div>
      <div class="rc-subject-score"><strong>${fmtPct(row.avg)}</strong>${badge(grade(row.avg), tone)}<span class="rc-delta ${chip.cls}">${esc(chip.text)}</span></div>
    </div>
    <div class="rc-compare-row"><span class="rc-compare-label">Student</span><div class="bar-track"><div class="bar-fill ${tone}" style="width:${studentWidth}%"></div></div><span class="rc-compare-val">${fmtPct(row.avg)}</span></div>
    <div class="rc-compare-row"><span class="rc-compare-label">Class avg</span><div class="bar-track"><div class="bar-fill grey" style="width:${classWidth}%"></div></div><span class="rc-compare-val">${row.classAvg == null ? '—' : fmtPct(row.classAvg)}</span></div>
  </div>`;
}
function subjectSectionHtml(d) {
  return `<div class="card rc-section" id="rc-subjects">
    <div class="card-head"><h2>📚 Subject performance vs class average</h2><div class="rc-legend"><span><i class="rc-swatch blue"></i> Student</span><span><i class="rc-swatch grey"></i> Class average</span></div></div>
    ${d.assessedSubjects.length ? d.assessedSubjects.map(subjectRowHtml).join('') : '<div class="empty">No subject marks have been published for this period yet.</div>'}
    ${d.unassessedSubjects.length ? `<div class="rc-unassessed"><strong>Not yet assessed:</strong> ${d.unassessedSubjects.map(row => `<span class="chip">${esc(row.subject.name)}</span>`).join('')}</div>` : ''}
    ${d.assessedSubjects.length ? `<div class="muted rc-section-note">Subject averages use the published exams in ${esc(reportPeriodLabel(d.year, d.term))}; class averages use students in the same class and exam group.</div>` : ''}
  </div>`;
}
function reportProgressItems(d) {
  if (d.rows.length > 16 && d.termAverages.length > 1) {
    return {
      aggregated: true,
      items: d.termAverages.map(term => {
        const termRows = d.rows.filter(row => (row.exam.term || 'Other') === term.term);
        const classValues = termRows.map(row => row.classAvg).filter(value => value != null);
        return { pct: term.avg, classAvg: averageOf(classValues), labels: [term.term, term.count + ' exam' + (term.count === 1 ? '' : 's'), ''], title: term.term + ' average across ' + term.count + ' exam' + (term.count === 1 ? '' : 's') };
      })
    };
  }
  const compact = d.rows.length > 5;
  return {
    aggregated: false,
    items: d.rows.map(row => {
      const subjectLabel = compact ? ((subjectById(row.exam.subjectId) || {}).code || truncateText(subjectName(row.exam.subjectId), 7)) : truncateText(subjectName(row.exam.subjectId), 13);
      const dateLabel = dateNice(row.exam.date).replace(/, \d{4}$/, '');
      const typeLabel = compact ? '' : truncateText((row.exam.type || 'Exam') + (row.exam.section ? ' · ' + row.exam.section : ''), 15);
      return { pct: row.pct, classAvg: row.classAvg, labels: compact ? [subjectLabel, dateLabel, ''] : [subjectLabel, typeLabel, dateLabel], title: row.exam.name };
    })
  };
}
function reportProgressSvg(items) {
  const width = 680, height = 252, padL = 34, padR = 16, padT = 28, padB = 62;
  const plotW = width - padL - padR, plotH = height - padT - padB;
  const count = items.length;
  if (!count) return '';
  const band = plotW / count;
  const barW = count === 1 ? 42 : Math.min(34, Math.max(9, (band - 20) / 2 - 4));
  const gap = 6;
  let svg = `<svg class="rc-chart" viewBox="0 0 ${width} ${height}" role="img" aria-label="Student marks compared with class averages across exams" preserveAspectRatio="xMidYMid meet">`;
  [0, 25, 50, 75, 100].forEach(value => {
    const y = padT + plotH - value / 100 * plotH;
    svg += `<line x1="${padL}" y1="${y.toFixed(1)}" x2="${width - padR}" y2="${y.toFixed(1)}" stroke="#e2e8f0" stroke-width="1"${value ? ' stroke-dasharray="3 4"' : ''}/>`;
    svg += `<text x="${padL - 8}" y="${(y + 3.5).toFixed(1)}" text-anchor="end" font-size="10" fill="#64748b">${value}</text>`;
  });
  svg += `<line x1="${padL}" y1="${padT + plotH}" x2="${width - padR}" y2="${padT + plotH}" stroke="#cbd5e1" stroke-width="1"/>`;
  const points = [];
  items.forEach((item, index) => {
    const center = padL + band * (index + 0.5);
    const studentPct = Math.max(0, Math.min(100, item.pct));
    const studentX = center - gap / 2 - barW;
    const studentH = Math.max(2, studentPct / 100 * plotH);
    const studentY = padT + plotH - studentH;
    svg += `<rect x="${studentX.toFixed(1)}" y="${studentY.toFixed(1)}" width="${barW.toFixed(1)}" height="${studentH.toFixed(1)}" rx="3" fill="#2563eb"><title>${esc(item.title)}: ${fmtPct(item.pct)}</title></rect>`;
    if (item.classAvg != null) {
      const classPct = Math.max(0, Math.min(100, item.classAvg));
      const classX = center + gap / 2;
      const classH = Math.max(1, classPct / 100 * plotH);
      const classY = padT + plotH - classH;
      svg += `<rect x="${classX.toFixed(1)}" y="${classY.toFixed(1)}" width="${barW.toFixed(1)}" height="${classH.toFixed(1)}" rx="3" fill="#cbd5e1"><title>${esc(item.title)} class average: ${fmtPct(item.classAvg)}</title></rect>`;
    }
    svg += `<text x="${(studentX + barW / 2).toFixed(1)}" y="${(studentY - 6).toFixed(1)}" text-anchor="middle" font-size="10.5" font-weight="700" fill="#1e3a8a">${fmtPct(item.pct)}</text>`;
    points.push({ x: studentX + barW / 2, y: studentY });
    const labels = item.labels || [];
    labels.forEach((label, lineIndex) => {
      if (!label) return;
      const y = padT + plotH + 17 + lineIndex * 13;
      const size = lineIndex === 0 ? 9.5 : 9;
      const weight = lineIndex === 0 ? ' font-weight="600"' : '';
      const fill = lineIndex === 0 ? '#475569' : lineIndex === 1 ? '#64748b' : '#94a3b8';
      svg += `<text x="${center.toFixed(1)}" y="${y.toFixed(1)}" text-anchor="middle" font-size="${size}"${weight} fill="${fill}">${esc(label)}</text>`;
    });
  });
  if (points.length > 1) svg += `<polyline points="${points.map(p => p.x.toFixed(1) + ',' + p.y.toFixed(1)).join(' ')}" fill="none" stroke="#1d4ed8" stroke-width="2" opacity="0.6"/>`;
  points.forEach(p => { svg += `<circle cx="${p.x.toFixed(1)}" cy="${p.y.toFixed(1)}" r="3.6" fill="#fff" stroke="#1d4ed8" stroke-width="2"/>`; });
  svg += '</svg>';
  return svg;
}
function attendanceDonutSvg(counts, rate) {
  const total = ATT_STATUSES.reduce((sum, status) => sum + (counts[status] || 0), 0);
  const radius = 54, circumference = 2 * Math.PI * radius, cx = 70, cy = 70;
  const colors = { present: '#16a34a', late: '#d97706', excused: '#2563eb', absent: '#dc2626' };
  let offset = 0, segments = '';
  ['present', 'late', 'excused', 'absent'].forEach(status => {
    const value = counts[status] || 0;
    if (!value || !total) return;
    const length = value / total * circumference;
    segments += `<circle cx="${cx}" cy="${cy}" r="${radius}" fill="none" stroke="${colors[status]}" stroke-width="16" stroke-dasharray="${length.toFixed(2)} ${(circumference - length).toFixed(2)}" stroke-dashoffset="${(-offset).toFixed(2)}" transform="rotate(-90 ${cx} ${cy})"><title>${status}: ${value}</title></circle>`;
    offset += length;
  });
  return `<svg class="rc-donut" viewBox="0 0 140 140" role="img" aria-label="Attendance ${fmtPct(rate)}"><circle cx="${cx}" cy="${cy}" r="${radius}" fill="none" stroke="#e2e8f0" stroke-width="16"/>${segments}<text x="${cx}" y="${cy - 1}" text-anchor="middle" font-size="24" font-weight="800" fill="#0f172a">${rate == null ? '—' : Math.round(rate) + '%'}</text><text x="${cx}" y="${cy + 16}" text-anchor="middle" font-size="9" fill="#64748b" letter-spacing=".06em">ATTENDANCE</text></svg>`;
}
function attendanceCardHtml(d) {
  const legendMeta = [['present', 'Present', '#16a34a'], ['late', 'Late', '#d97706'], ['excused', 'Excused', '#2563eb'], ['absent', 'Absent', '#dc2626']];
  const legend = legendMeta.map(([status, label, color]) => `<div class="rc-legend-item"><i class="rc-dot" style="background:${color}"></i><span>${label}</span><strong>${d.attCounts[status]}</strong><span class="muted">· ${d.attTotal ? Math.round(d.attCounts[status] / d.attTotal * 100) + '%' : '0%'}</span></div>`).join('');
  const statusTone = { present: 'green', late: 'amber', excused: 'blue', absent: 'red' };
  const recent = d.attRows.map(a => `<tr><td>${esc(dateNice(a.date))}</td><td>${badge(String(a.status || '').charAt(0).toUpperCase() + String(a.status || '').slice(1), statusTone[a.status] || '')}</td><td>${esc(a.className || '—')}${a.section ? ' / ' + esc(a.section) : ''}</td><td class="muted">${esc(a.remarks || '—')}</td></tr>`).join('');
  return `<div class="card rc-section" id="rc-attendance">
    <div class="card-head"><h2>🗓️ Attendance summary</h2>${d.attTotal ? badge(d.attTotal + ' day' + (d.attTotal === 1 ? '' : 's') + ' recorded', 'teal') : ''}</div>
    ${d.attTotal ? `<div class="rc-attendance">${attendanceDonutSvg(d.attCounts, d.attRate)}<div class="rc-donut-legend">${legend}<div class="muted" style="margin-top:6px">Full academic year ${esc(d.year || state.settings.academicYear)}. The rate counts present, late and excused days as attended.</div></div></div>
      ${d.attRows.length ? `<div class="table-wrap rc-att-table"><table><thead><tr><th>Recent day</th><th>Status</th><th>Class</th><th>Remarks</th></tr></thead><tbody>${recent}</tbody></table></div>` : ''}` : `<div class="empty">No attendance records for ${esc(d.year || 'this academic year')} yet.</div>`}
  </div>`;
}
function progressCardHtml(d) {
  const progress = reportProgressItems(d);
  let note = '';
  if (progress.aggregated) note = `${esc(reportPeriodLabel(d.year, d.term))} · term averages across ${d.rows.length} published exams · each bar compares the student with the class average.`;
  else if (d.rows.length) note = `${esc(reportPeriodLabel(d.year, d.term))} · ${d.rows.length} published exam${d.rows.length === 1 ? '' : 's'} · each bar shows the percentage of that exam's maximum marks.${d.rows.length > 5 ? ' Subject codes are used on the axis.' : ''}`;
  return `<div class="card rc-section" id="rc-progress">
    <div class="card-head"><h2>📈 Progress across exams</h2><div class="rc-legend"><span><i class="rc-swatch blue"></i> Student</span><span><i class="rc-swatch grey"></i> Class average</span></div></div>
    ${d.rows.length ? `<div class="rc-chart-wrap">${reportProgressSvg(progress.items)}</div><div class="muted">${note}</div>` : '<div class="empty">No published exams in this period yet.</div>'}
  </div>`;
}
function reportNarrative(d, student, period) {
  const first = String(student.name || 'The student').split(/\s+/)[0];
  const top = d.strengths[0] || d.assessedSubjects[0] || null;
  const focus = d.focus[0] || null;
  if (!d.rows.length) {
    const attSentence = d.attTotal ? `Attendance for the academic year is ${fmtPct(d.attRate)} with ${d.attCounts.absent} recorded absence${d.attCounts.absent === 1 ? '' : 's'} across ${d.attTotal} recorded day${d.attTotal === 1 ? '' : 's'}.` : 'No attendance records are available for this academic year yet.';
    return `No marks have been published for ${first} in ${period}. ${attSentence} Once assessments are published, this report will summarise subject performance against the class average, progress across exams and areas for development.`;
  }
  let text = `${first} recorded an overall average of ${fmtPct(d.overall)} (grade ${grade(d.overall)}) across ${d.rows.length} published exam${d.rows.length === 1 ? '' : 's'} in ${period}.`;
  if (d.rank && d.classAverage != null) text += ` ${first} ranks ${ordinal(d.rank)} of ${d.assessedCount} assessed student${d.assessedCount === 1 ? '' : 's'} in ${student.className}; this class rank is measured against a class average of ${fmtPct(d.classAverage)}.`;
  if (top) {
    const topLabel = top.avg >= 60 && (top.classAvg == null || top.avg >= top.classAvg - 5) ? 'The strongest result is' : 'The highest-scoring subject is';
    text += ` ${topLabel} ${top.subject.name} at ${fmtPct(top.avg)} (grade ${grade(top.avg)}), ${reportDeltaText(top.avg, top.classAvg)}.`;
  }
  if (focus) text += ` ${focus.subject.name} needs the most attention at ${fmtPct(focus.avg)} (grade ${grade(focus.avg)}), ${reportDeltaText(focus.avg, focus.classAvg)}; short, regular practice and a check-in with the subject teacher are recommended.`;
  else if (d.assessedSubjects.length) text += ' No subject is currently flagged for concern, so continuing the current study routine is encouraged.';
  if (d.trend) {
    const direction = d.trend.delta >= 2 ? 'an improving trend' : d.trend.delta <= -2 ? 'a declining trend' : 'steady progress';
    text += ` Across the year, the term average moved from ${fmtPct(d.trend.from.avg)} in ${d.trend.from.term} to ${fmtPct(d.trend.to.avg)} in ${d.trend.to.term}, showing ${direction}.`;
  }
  if (d.attTotal) text += ` Attendance for the academic year is ${fmtPct(d.attRate)} (${d.attCounts.absent} absence${d.attCounts.absent === 1 ? '' : 's'} from ${d.attTotal} recorded day${d.attTotal === 1 ? '' : 's'}).`;
  else text += ' No attendance records are available for this academic year yet.';
  return text;
}
function analysisCardHtml(d) {
  const period = reportPeriodLabel(d.year, d.term);
  const strengths = d.strengths.length
    ? d.strengths.map(row => `<li><strong>${esc(row.subject.name)}</strong> — ${fmtPct(row.avg)} (grade ${grade(row.avg)}), ${esc(reportDeltaText(row.avg, row.classAvg))}.</li>`).join('')
    : `<li class="muted">${d.rows.length ? 'No standout strengths yet; performance is still developing across the assessed subjects.' : 'No published results to analyse yet.'}</li>`;
  const focus = d.focus.length
    ? d.focus.map(row => `<li><strong>${esc(row.subject.name)}</strong> — ${fmtPct(row.avg)} (grade ${grade(row.avg)}), ${esc(reportDeltaText(row.avg, row.classAvg))}.</li>`).join('')
    : `<li class="muted">${d.rows.length ? 'No subject is currently flagged for concern. Keep up the current study routine.' : 'No published results to analyse yet.'}</li>`;
  return `<div class="card rc-section" id="rc-analysis">
    <div class="card-head"><h2>🧠 Strengths, Weaknesses &amp; Narrative Analysis</h2>${badge(d.standing.label, d.standing.color)}</div>
    <div class="rc-standing">
      <span><strong>Class Rank:</strong> ${d.rank ? `${ordinal(d.rank)} of ${d.assessedCount}` : 'Not ranked yet'}</span>
      <span><strong>Class Average:</strong> ${fmtPct(d.classAverage)}</span>
      <span><strong>Attendance:</strong> ${fmtPct(d.attRate)}</span>
      <span><strong>Period:</strong> ${esc(period)}</span>
      ${d.trend ? `<span><strong>Trend:</strong> ${esc(d.trend.label)} (${fmtPct(d.trend.from.avg)} → ${fmtPct(d.trend.to.avg)})</span>` : ''}
    </div>
    <div class="muted rc-standing-note">Class rank and class average use students in the same class with published results in this period.</div>
    <div class="rc-two-col">
      <div class="rc-insight good"><h3>✅ Strengths</h3><ul>${strengths}</ul></div>
      <div class="rc-insight focus"><h3>🎯 Areas for improvement</h3><ul>${focus}</ul></div>
    </div>
    <h3 class="rc-narrative-title">Narrative analysis</h3>
    <div class="rc-narrative" id="rcNarrative">${esc(reportNarrative(d, d.student, period))}</div>
  </div>`;
}
function examDetailCardHtml(d) {
  return `<div class="card rc-section" id="rc-exams">
    <div class="card-head"><h2>📝 Exam details <span class="count">${d.rows.length}</span></h2><span class="muted">${esc(reportPeriodLabel(d.year, d.term))}</span></div>
    ${d.rows.length ? `<div class="table-wrap"><table class="rc-exam-table"><thead><tr><th>Exam</th><th>Subject</th><th>Type</th><th>Date</th><th>Term</th><th>Marks</th><th>Score</th><th>Grade</th><th>Class avg</th><th>Remarks</th></tr></thead><tbody>${d.rows.map(row => `<tr><td><strong>${esc(row.exam.name)}</strong></td><td>${esc(subjectName(row.exam.subjectId))}</td><td>${esc(row.exam.type || '—')}</td><td>${esc(dateNice(row.exam.date))}</td><td>${esc(row.exam.term || '—')}</td><td>${esc(row.result.marks)} / ${esc(row.exam.maxMarks)}</td><td><strong>${fmtPct(row.pct)}</strong></td><td>${badge(grade(row.pct), gradeTone(row.pct))}</td><td>${fmtPct(row.classAvg)}</td><td>${esc(row.result.remarks || '—')}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No exam results have been published for this selection.</div>'}
  </div>`;
}
function reportCardHtml(ctx) {
  const { student, year, term } = ctx;
  const d = reportData(student, year, term);
  const period = reportPeriodLabel(year, term);
  const guardian = state.parents.filter(p => (p.children || []).map(Number).includes(Number(student.id))).map(p => p.name).join(', ') || '—';
  const initials = String(student.name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map(part => part.charAt(0).toUpperCase()).join('') || '?';
  return `<article class="report-card" id="reportCard" data-student-id="${Number(student.id)}" data-year="${esc(year)}" data-term="${esc(term)}">
    <div class="rc-hero">
      <div class="rc-hero-main">
        <div class="rc-school"><span class="rc-crest">🏫</span><div><div class="rc-school-name">${esc(state.settings.siteName)}</div><div class="rc-school-sub">Student Report Card · ${esc(period)}</div></div></div>
        <h1 class="rc-title">Student Report Card</h1>
        <div class="rc-student-line">
          <span class="rc-avatar">${esc(initials)}</span>
          <div><strong>${esc(student.name)}</strong><div class="rc-student-meta">${esc(student.className)}${student.section ? ' / ' + esc(student.section) : ''} · Enrollment ${esc(student.enrollmentNo || '—')} · ${esc(student.status || 'Active')}</div></div>
          <span class="rc-hero-badge">${badge(d.standing.label, d.standing.color)}</span>
        </div>
      </div>
      <div class="rc-hero-side">
        <div class="rc-meta"><span>Academic period</span><strong>${esc(period)}</strong></div>
        <div class="rc-meta"><span>Generated</span><strong>${esc(dateNice(todayISO()))}</strong></div>
        <div class="rc-meta"><span>Guardian</span><strong>${esc(guardian)}</strong></div>
      </div>
    </div>
    ${student.status && student.status !== 'Active' ? notice(`Student status is <strong>${esc(student.status)}</strong>; this report reflects the published results on record.`, true) : ''}
    <div class="stats-grid rc-stats">
      ${statCard('Overall Average', fmtPct(d.overall), d.rows.length ? `${d.rows.length} exam${d.rows.length === 1 ? '' : 's'} · ${esc(period)}` : 'No published results yet', gradeTone(d.overall))}
      ${statCard('Overall Grade', d.overall == null ? '—' : esc(grade(d.overall)), d.overall == null ? 'Awaiting results' : 'Computed from percentage', gradeTone(d.overall))}
      ${statCard('Class Rank', d.rank ? `#${d.rank} of ${d.assessedCount}` : '—', d.rank ? `${esc(student.className)} · ${d.assessedCount} assessed` : 'Not ranked yet', 'purple')}
      ${statCard('Class Average', fmtPct(d.classAverage), d.assessedCount ? `${d.assessedCount} assessed in ${esc(student.className)}` : 'No class data yet', 'blue')}
      ${statCard('Attendance', d.attRate == null ? '—' : fmtPct(d.attRate), d.attTotal ? `${d.attTotal} record${d.attTotal === 1 ? '' : 's'} · ${d.attCounts.absent} absent` : 'No records this year', d.attRate != null && d.attRate < 75 ? 'red' : 'teal')}
    </div>
    <div class="rc-two">
      ${subjectSectionHtml(d)}
      ${attendanceCardHtml(d)}
    </div>
    ${progressCardHtml(d)}
    ${analysisCardHtml(d)}
    ${examDetailCardHtml(d)}
    <div class="rc-signatures">
      <div class="rc-signature">Class Teacher's Signature</div>
      <div class="rc-signature">Principal's Signature</div>
    </div>
    <div class="rc-footnote">Report generated on ${esc(dateNice(todayISO()))} for ${esc(student.name)} · ${esc(state.settings.siteName)} · Static demo data</div>
  </article>`;
}
function reportFilterHtml(ctx) {
  const { students, student, year, term, years, terms } = ctx;
  const canPick = state.role === 'Admin' || state.role === 'Teacher' || students.length > 1;
  const studentControl = canPick
    ? `<select id="rcStudent" onchange="setReportStudent(this.value)">${students.map(s => `<option value="${s.id}"${Number(s.id) === Number(student.id) ? ' selected' : ''}>${esc(s.name)} — ${esc(s.className)}${s.section ? '/' + esc(s.section) : ''}${s.status && s.status !== 'Active' ? ' (' + esc(s.status) + ')' : ''}</option>`).join('')}</select>`
    : `<div class="rc-fixed-student"><strong>${esc(student.name)}</strong><span class="muted">${esc(student.className)}${student.section ? ' / ' + esc(student.section) : ''} · ${esc(student.enrollmentNo || '')}</span></div>`;
  const yearControl = `<select id="rcYear" onchange="setReportYear(this.value)">${years.map(y => `<option value="${esc(y)}"${y === year ? ' selected' : ''}>${esc(y)}</option>`).join('')}</select>`;
  const termControl = `<select id="rcTerm" onchange="setReportTerm(this.value)"><option value=""${term === '' ? ' selected' : ''}>All terms</option>${terms.map(t => `<option value="${esc(t)}"${t === term ? ' selected' : ''}>${esc(t)}</option>`).join('')}</select>`;
  let scopeNote = '';
  if (state.role === 'Admin') scopeNote = `All ${students.length} student${students.length === 1 ? '' : 's'} are available to administrators.`;
  else if (state.role === 'Teacher') { const classes = teacherClassNames(); scopeNote = classes.length ? `Teacher view is limited to students in your classes: ${classes.join(', ')}.` : 'No classes are assigned to your account yet.'; }
  else scopeNote = students.length > 1 ? 'Choose which linked student to view.' : 'Showing the student linked to your account.';
  return `<div class="card no-print rc-filters">
    <div class="form-grid">
      <div class="field"><label${canPick ? ' for="rcStudent"' : ''}>Student</label>${studentControl}</div>
      <div class="field"><label for="rcYear">Academic year</label>${yearControl}</div>
      <div class="field"><label for="rcTerm">Term</label>${termControl}</div>
    </div>
    <div class="muted" style="margin-top:8px">${esc(scopeNote)}</div>
  </div>`;
}
function renderReportCardsPage() {
  const ctx = reportContext();
  const actions = `<button class="btn secondary small no-print" onclick="exportReportCsv()">⬇ Export CSV</button><button class="btn small no-print" onclick="printReportCard()">🖨 Print / Save PDF</button>`;
  const head = pageHead('Report Cards', 'Printable student report cards with subject analysis, attendance summary and exam detail.', actions);
  if (!ctx.students.length) {
    let msg = 'No students are available to report on yet.';
    if (state.role === 'Teacher') msg = 'No students are assigned to your classes yet.';
    else if (state.role === 'Student' || state.role === 'Parent') msg = 'No student profile is linked to this account yet.';
    return `${head}${notice(esc(msg), true)}`;
  }
  return `${head}${reportFilterHtml(ctx)}${reportCardHtml(ctx)}`;
}
function setReportStudent(value) { const id = Number(value); if (id) { ui.reportCards.studentId = id; render(); } }
function setReportYear(value) {
  ui.reportCards.year = value;
  if (ui.reportCards.termSet && ui.reportCards.term && !reportTermsFor(value).includes(ui.reportCards.term)) ui.reportCards.term = '';
  render();
}
function setReportTerm(value) { ui.reportCards.term = value || ''; ui.reportCards.termSet = true; render(); }
function reportCsvCell(value) { return `"${String(value == null ? '' : value).replace(/"/g, '""')}"`; }
function buildReportCsv(d) {
  const period = reportPeriodLabel(d.year, d.term);
  const rows = [];
  rows.push(['School', state.settings.siteName]);
  rows.push(['Report Card', d.student.name]);
  rows.push(['Class', d.student.className + (d.student.section ? ' / ' + d.student.section : '')]);
  rows.push(['Enrollment', d.student.enrollmentNo || '']);
  rows.push(['Academic Year', d.year || '']);
  rows.push(['Term', d.term || 'All terms']);
  rows.push(['Period', period]);
  rows.push(['Overall Average (%)', d.overall == null ? '' : round1(d.overall)]);
  rows.push(['Overall Grade', d.overall == null ? '' : grade(d.overall)]);
  rows.push(['Class Rank', d.rank ? d.rank + ' of ' + d.assessedCount : 'Not ranked']);
  rows.push(['Class Average (%)', d.classAverage == null ? '' : round1(d.classAverage)]);
  rows.push(['Attendance Rate (%)', d.attRate == null ? '' : round1(d.attRate)]);
  rows.push(['Attendance Present', d.attCounts.present]);
  rows.push(['Attendance Late', d.attCounts.late]);
  rows.push(['Attendance Excused', d.attCounts.excused]);
  rows.push(['Attendance Absent', d.attCounts.absent]);
  rows.push([]);
  rows.push(['Subject', 'Exams', 'Student Average (%)', 'Grade', 'Class Average (%)', 'Difference (pts)']);
  d.assessedSubjects.forEach(row => rows.push([row.subject.name, row.examCount, round1(row.avg), grade(row.avg), row.classAvg == null ? '' : round1(row.classAvg), row.classAvg == null ? '' : round1(row.avg - row.classAvg)]));
  d.unassessedSubjects.forEach(row => rows.push([row.subject.name, 0, '', 'Not assessed', '', '']));
  rows.push([]);
  rows.push(['Exam', 'Subject', 'Type', 'Term', 'Date', 'Marks', 'Max Marks', 'Percentage (%)', 'Grade', 'Class Average (%)', 'Remarks']);
  d.rows.forEach(row => rows.push([row.exam.name, subjectName(row.exam.subjectId), row.exam.type || '', row.exam.term || '', row.exam.date || '', row.result.marks, row.exam.maxMarks, round1(row.pct), grade(row.pct), row.classAvg == null ? '' : round1(row.classAvg), row.result.remarks || '']));
  rows.push([]);
  rows.push(['Narrative', reportNarrative(d, d.student, period)]);
  return rows.map(row => row.map(reportCsvCell).join(',')).join('\r\n');
}
function downloadTextFile(filename, text, mime) {
  const blob = new Blob([text], { type: mime || 'text/plain;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url; link.download = filename; link.style.display = 'none';
  document.body.appendChild(link); link.click(); link.remove();
  URL.revokeObjectURL(url);
}
function exportReportCsv() {
  const ctx = reportContext();
  if (!ctx.student) { toast('No student is available to export.'); return; }
  const d = reportData(ctx.student, ctx.year, ctx.term);
  const csv = buildReportCsv(d);
  const safeName = String(ctx.student.name || 'student').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'student';
  const fileYear = String(ctx.year || 'year').replace(/[^0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'year';
  const fileTerm = (ctx.term || 'all-terms').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'all-terms';
  downloadTextFile(`report-card-${safeName}-${fileYear}-${fileTerm}.csv`, csv, 'text/csv;charset=utf-8');
  logAction('Exported report card CSV', `${ctx.student.name} · ${reportPeriodLabel(ctx.year, ctx.term)}`);
  save(); toast('Report card CSV exported.');
}
function printReportCard() {
  if (!document.getElementById('reportCard')) { toast('Open a report card to print.'); return; }
  window.print();
}
function exportReportCardCsv() { return exportReportCsv(); }
function printReport() { return printReportCard(); }

/* ---------- system updates (Admin only, simulated) ---------- */
const UPDATE_PROMPT_KEY = 'school_crm_update_prompt_seen';
const UPDATE_RELEASE_NOTES = [
  'Printable student report cards with CSV export and print / Save as PDF',
  'Subject performance vs class average and progress-across-exams charts',
  'One-click System Updates with release notes, history and audit logging',
  'Attendance insights, class ranking and narrative analysis on report cards',
  'Responsive layout, accessibility and performance refinements'
];
const UPDATE_STEPS = [
  { at: 0, label: 'Downloading release package', detail: 'Fetching school-crm-v1.1.0.zip (simulated)' },
  { at: 20, label: 'Verifying package integrity', detail: 'Checksum and signature checks passed' },
  { at: 36, label: 'Backing up the current installation', detail: 'Rollback snapshot created' },
  { at: 54, label: 'Installing application files', detail: '12 files updated' },
  { at: 72, label: 'Running database migrations', detail: 'No breaking schema changes' },
  { at: 88, label: 'Clearing caches and running health checks', detail: 'All health checks passed' }
];
let updatePromptMemory = false;
function updatePromptSeen() { if (updatePromptMemory) return true; try { return sessionStorage.getItem(UPDATE_PROMPT_KEY) === '1'; } catch (e) { return false; } }
function markUpdatePromptSeen() { updatePromptMemory = true; try { sessionStorage.setItem(UPDATE_PROMPT_KEY, '1'); } catch (e) {} }
function resetUpdatePromptSeen() { updatePromptMemory = false; try { sessionStorage.removeItem(UPDATE_PROMPT_KEY); } catch (e) {} }
function updateAvailable() { return String(state.update.latestVersion) !== String(state.update.installedVersion); }
function updateBadgeCount() { return updateAvailable() ? 1 : 0; }
function updateStepIndex(progress) { let index = 0; UPDATE_STEPS.forEach((step, i) => { if (progress >= step.at) index = i; }); return index; }
function checkForUpdates() {
  if (state.role !== 'Admin') return;
  if (ui.updates.applying) { toast('An update is already in progress.'); return; }
  if (ui.updates.checking) return;
  ui.updates.checking = true;
  ui.updates.prompt = false;
  ui.updates.modal = 'checking';
  if (ui.updates.checkTimer) { clearTimeout(ui.updates.checkTimer); ui.updates.checkTimer = null; }
  render();
  ui.updates.checkTimer = setTimeout(() => {
    ui.updates.checkTimer = null;
    ui.updates.checking = false;
    state.update.checkedAt = new Date().toISOString();
    const available = updateAvailable();
    logAction('Checked for updates', available ? `v${state.update.latestVersion} available (installed v${state.update.installedVersion})` : `Up to date on v${state.update.installedVersion}`);
    save();
    ui.updates.modal = available ? 'available' : 'uptodate';
    render();
  }, 900);
}
function openUpdateModal() {
  if (state.role !== 'Admin') return;
  if (ui.updates.applying) { ui.updates.modal = 'progress'; renderUpdateLayer(); return; }
  if (ui.updates.checking) { ui.updates.modal = 'checking'; renderUpdateLayer(); return; }
  ui.updates.prompt = false;
  ui.updates.modal = updateAvailable() ? 'available' : 'uptodate';
  renderUpdateLayer();
}
function closeUpdateModal() {
  if (ui.updates.applying) return;
  if (ui.updates.checking) {
    if (ui.updates.checkTimer) { clearTimeout(ui.updates.checkTimer); ui.updates.checkTimer = null; }
    ui.updates.checking = false;
    ui.updates.modal = null;
    render();
    return;
  }
  const wasSuccess = ui.updates.modal === 'success';
  ui.updates.modal = null;
  if (wasSuccess) render(); else renderUpdateLayer();
}
function remindLater() {
  markUpdatePromptSeen();
  ui.updates.prompt = false;
  if (ui.updates.applying) { renderUpdateLayer(); return; }
  if (ui.updates.checking) {
    if (ui.updates.checkTimer) { clearTimeout(ui.updates.checkTimer); ui.updates.checkTimer = null; }
    ui.updates.checking = false;
    ui.updates.modal = null;
    render();
    toast('Update reminder postponed until next session.');
    return;
  }
  const wasSuccess = ui.updates.modal === 'success';
  ui.updates.modal = null;
  if (wasSuccess) render(); else renderUpdateLayer();
  toast('Update reminder postponed until next session.');
}
function dismissUpdatePrompt() {
  markUpdatePromptSeen();
  ui.updates.prompt = false;
  renderUpdateLayer();
}
function startUpdate() {
  if (state.role !== 'Admin') return;
  if (ui.updates.applying) return;
  if (!updateAvailable()) {
    ui.updates.prompt = false;
    ui.updates.modal = 'uptodate';
    renderUpdateLayer();
    toast('School CRM is already up to date.');
    return;
  }
  markUpdatePromptSeen();
  if (ui.updates.checkTimer) { clearTimeout(ui.updates.checkTimer); ui.updates.checkTimer = null; }
  ui.updates.checking = false;
  ui.updates.prompt = false;
  ui.updates.modal = 'progress';
  ui.updates.applying = true;
  ui.updates.progress = 0;
  ui.updates.step = 0;
  renderUpdateLayer();
  if (ui.updates.timer) clearInterval(ui.updates.timer);
  ui.updates.timer = setInterval(() => {
    if (!ui.updates.applying) { clearInterval(ui.updates.timer); ui.updates.timer = null; return; }
    ui.updates.progress = Math.min(100, ui.updates.progress + 10);
    ui.updates.step = updateStepIndex(ui.updates.progress);
    if (ui.updates.progress >= 100) { finishUpdate(); return; }
    renderUpdateLayer();
  }, 200);
}
function finishUpdate() {
  if (ui.updates.timer) { clearInterval(ui.updates.timer); ui.updates.timer = null; }
  const from = state.update.installedVersion;
  const to = state.update.latestVersion;
  state.update.installedVersion = to;
  state.update.checkedAt = new Date().toISOString();
  const history = Array.isArray(state.update.history) ? state.update.history : [];
  const entryId = history.reduce((max, entry) => Math.max(max, Number(entry.id) || 0), 0) + 1;
  history.unshift({ id: entryId, version: to, fromVersion: from, installedAt: new Date().toISOString(), user: (currentUser() || {}).name || state.role, note: 'Simulated one-click update from the demo update center' });
  state.update.history = history;
  logAction('System update installed', `Updated from v${from} to v${to} (simulated)`);
  save();
  ui.updates.applying = false;
  ui.updates.progress = 100;
  ui.updates.step = UPDATE_STEPS.length - 1;
  ui.updates.modal = 'success';
  render();
  toast(`School CRM updated to v${to}.`);
}
function cancelUpdateSimulation() {
  if (ui.updates.timer) { clearInterval(ui.updates.timer); ui.updates.timer = null; }
  if (ui.updates.checkTimer) { clearTimeout(ui.updates.checkTimer); ui.updates.checkTimer = null; }
  if (ui.updates.autoTimer) { clearTimeout(ui.updates.autoTimer); ui.updates.autoTimer = null; }
  ui.updates.checking = false;
  ui.updates.applying = false;
  ui.updates.progress = 0;
  ui.updates.step = 0;
  ui.updates.modal = null;
  ui.updates.prompt = false;
}
function maybeAutoShowUpdatePrompt() {
  if (state.role !== 'Admin' || !updateAvailable()) return;
  if (state.tab === 'system-updates') return;
  if (ui.updates.prompt || ui.updates.modal || ui.updates.applying || ui.updates.checking) return;
  if (ui.updates.autoTimer || updatePromptSeen()) return;
  ui.updates.autoTimer = setTimeout(() => {
    ui.updates.autoTimer = null;
    if (state.role !== 'Admin' || !updateAvailable()) return;
    if (state.tab === 'system-updates' || ui.updates.prompt || ui.updates.modal || ui.updates.applying || ui.updates.checking) return;
    if (updatePromptSeen()) return;
    markUpdatePromptSeen();
    ui.updates.prompt = true;
    renderUpdateLayer();
  }, 800);
}
function viewUpdateAudit() { ui.updates.modal = null; ui.updates.prompt = false; go('audit'); }
function renderUpdateLayer() {
  const layer = document.getElementById('updateLayer');
  if (!layer) return;
  if (state.role !== 'Admin') { layer.innerHTML = ''; return; }
  let html = '';
  if (ui.updates.prompt) html += updatePromptHtml();
  if (ui.updates.modal) html += updateModalHtml();
  layer.innerHTML = html;
}
function updatePromptHtml() {
  const u = state.update;
  return `<div id="updatePrompt" class="update-prompt no-print" role="status" aria-live="polite">
    <button class="update-prompt-close" onclick="dismissUpdatePrompt()" aria-label="Dismiss update notification">×</button>
    <div class="update-prompt-head"><span class="update-prompt-icon">⬆️</span><div><strong>Update available</strong><div class="muted">v${esc(u.installedVersion)} → v${esc(u.latestVersion)} · ${esc(u.releaseName || 'New release')}</div></div></div>
    <div class="update-prompt-body">A new School CRM release is ready to install. Updating is simulated in this demo and takes about two seconds.</div>
    <div class="update-prompt-actions"><button class="btn small" id="updatePromptInstallBtn" onclick="startUpdate()">Update now</button><button class="btn secondary small" onclick="remindLater()">Remind me later</button></div>
  </div>`;
}
function updateModalHtml() {
  const u = state.update;
  const modal = ui.updates.modal;
  if (modal === 'checking') {
    return `<div class="update-backdrop" role="presentation"><div class="update-modal" id="updateModal" role="dialog" aria-modal="true" aria-labelledby="updateModalTitle" data-update-modal="checking">
      <div class="update-modal-head"><span class="update-spinner"></span><div><h2 id="updateModalTitle">Checking for updates</h2><p class="muted">Contacting the release channel… (simulated, no network request is made)</p></div></div>
      <div class="update-note">The static demo simulates a release check using local demo state. In production this step requests the latest GitHub commit metadata and compares it with the installed commit.</div>
      <div class="update-modal-actions"><button class="btn secondary" onclick="closeUpdateModal()">Cancel</button></div>
    </div></div>`;
  }
  if (modal === 'uptodate') {
    return `<div class="update-backdrop" onclick="closeUpdateModal()"><div class="update-modal" id="updateModal" role="dialog" aria-modal="true" aria-labelledby="updateModalTitle" data-update-modal="uptodate" onclick="event.stopPropagation()">
      <div class="update-modal-head"><span class="update-icon green">✓</span><div><h2 id="updateModalTitle">You're up to date</h2><p class="muted">School CRM v${esc(u.installedVersion)} is the latest version</p></div><button class="update-x" onclick="closeUpdateModal()" aria-label="Close">×</button></div>
      <div class="update-version-compare"><div><span>Installed</span><strong>v${esc(u.installedVersion)}</strong></div><span class="update-arrow">→</span><div><span>Latest</span><strong>v${esc(u.latestVersion)}</strong></div></div>
      <div class="update-note">${u.checkedAt ? 'Last checked ' + esc(dateTimeNice(u.checkedAt)) + '. ' : ''}New releases will appear here and in the sidebar when they become available.</div>
      <div class="update-modal-actions"><button class="btn" onclick="closeUpdateModal()">Close</button></div>
    </div></div>`;
  }
  if (modal === 'available') {
    return `<div class="update-backdrop" onclick="closeUpdateModal()"><div class="update-modal" id="updateModal" role="dialog" aria-modal="true" aria-labelledby="updateModalTitle" data-update-modal="available" onclick="event.stopPropagation()">
      <div class="update-modal-head"><span class="update-icon amber">⬆️</span><div><h2 id="updateModalTitle">Update available</h2><p class="muted">School CRM v${esc(u.latestVersion)} is ready to install</p></div><button class="update-x" onclick="closeUpdateModal()" aria-label="Close">×</button></div>
      <div class="update-version-compare"><div><span>Installed</span><strong>v${esc(u.installedVersion)}</strong></div><span class="update-arrow">→</span><div><span>Latest</span><strong>v${esc(u.latestVersion)}</strong></div></div>
      <h3 class="update-subtitle">What's new in v${esc(u.latestVersion)}</h3>
      <ul class="update-notes">${UPDATE_RELEASE_NOTES.map(note => `<li>${esc(note)}</li>`).join('')}</ul>
      <div class="update-note">This update asks you to confirm before starting. In the static demo, installation is simulated and no files or network requests are touched. Your demo data stays intact.</div>
      <div class="update-modal-actions"><button class="btn success" id="updateModalInstallBtn" onclick="startUpdate()">Update now</button><button class="btn secondary" onclick="remindLater()">Remind me later</button></div>
    </div></div>`;
  }
  if (modal === 'progress') {
    const progress = Math.max(0, Math.min(100, Math.round(ui.updates.progress || 0)));
    const stepIndex = updateStepIndex(progress);
    const steps = UPDATE_STEPS.map((step, index) => {
      const stateClass = index < stepIndex || progress >= 100 ? 'done' : index === stepIndex ? 'active' : '';
      const mark = stateClass === 'done' ? '✓' : stateClass === 'active' ? '•' : (index + 1);
      return `<li class="${stateClass}"><span class="update-step-dot">${mark}</span><span><strong>${esc(step.label)}</strong><span class="muted"> — ${esc(step.detail)}</span></span></li>`;
    }).join('');
    return `<div class="update-backdrop" role="presentation"><div class="update-modal" id="updateModal" role="dialog" aria-modal="true" aria-labelledby="updateModalTitle" data-update-modal="progress">
      <div class="update-modal-head"><span class="update-spinner"></span><div><h2 id="updateModalTitle">Updating School CRM</h2><p class="muted">v${esc(u.installedVersion)} → v${esc(u.latestVersion)} · simulated install</p></div></div>
      <div class="update-progress-top"><span>${esc(UPDATE_STEPS[stepIndex].label)}…</span><strong id="updateProgressValue">${progress}%</strong></div>
      <div class="update-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${progress}"><div class="update-progress-fill" style="width:${progress}%"></div></div>
      <ul class="update-steps">${steps}</ul>
      <div class="update-note">This is a simulated update. Please keep this dialog open; it closes automatically when the health checks finish.</div>
    </div></div>`;
  }
  if (modal === 'success') {
    const latest = u.history && u.history[0];
    const from = latest && latest.fromVersion ? latest.fromVersion : '1.0.0';
    return `<div class="update-backdrop" onclick="closeUpdateModal()"><div class="update-modal" id="updateModal" role="dialog" aria-modal="true" aria-labelledby="updateModalTitle" data-update-modal="success" onclick="event.stopPropagation()">
      <div class="update-modal-head"><span class="update-icon green">✓</span><div><h2 id="updateModalTitle">Update complete</h2><p class="muted">School CRM is now running v${esc(u.installedVersion)}</p></div><button class="update-x" onclick="closeUpdateModal()" aria-label="Close">×</button></div>
      <div class="update-version-compare"><div><span>Previous</span><strong>v${esc(from)}</strong></div><span class="update-arrow">→</span><div><span>Now running</span><strong>v${esc(u.installedVersion)}</strong></div></div>
      <div class="update-success"><strong>All checks passed.</strong> The simulated update applied cleanly, your demo data is intact and an entry has been added to the audit trail.</div>
      <div class="update-note">In production, the update center downloads the signed release package, backs up the current installation and applies database migrations safely.</div>
      <div class="update-modal-actions"><button class="btn success" onclick="closeUpdateModal()">Done</button><button class="btn secondary" onclick="viewUpdateAudit()">View audit trail</button></div>
    </div></div>`;
  }
  return '';
}
function renderUpdatesPage() {
  if (state.role !== 'Admin') return notice('Only administrators can manage system updates.');
  const u = state.update;
  const available = updateAvailable();
  const checking = ui.updates.checking;
  const history = Array.isArray(u.history) ? u.history : [];
  const historyRows = history.length
    ? history.map(entry => `<tr><td><strong>v${esc(entry.version)}</strong>${entry.version === u.installedVersion ? ' ' + badge('Current', 'green') : ''}</td><td>${esc(entry.fromVersion || '—')}</td><td>${esc(dateTimeNice(entry.installedAt))}</td><td>${esc(entry.user || 'Admin')}</td><td class="muted">${esc(entry.note || '')}</td></tr>`).join('')
    : '<tr><td colspan="5" class="empty">No updates applied yet.</td></tr>';
  const checkBtn = `<button class="btn secondary small no-print" id="checkUpdatesBtn" onclick="checkForUpdates()"${checking ? ' disabled' : ''}>${checking ? '⏳ Checking…' : '🔄 Check for updates'}</button>`;
  return `${pageHead('System Updates', 'Preview of the upcoming one-click update center — simulated locally for this static demo.', checkBtn)}
    ${notice('This static preview simulates the update centre. Version checks and installation use mock state stored in your browser — no GitHub requests are made and no files are changed. The production updater tracks GitHub commit SHAs; the demo uses mock version numbers instead.')}
    <div class="stats-grid">
      ${statCard('Installed version', `v${esc(u.installedVersion)}`, 'Stable release channel', 'blue')}
      ${statCard('Latest release', `v${esc(u.latestVersion)}`, esc(u.releaseName || 'Latest stable'), available ? 'amber' : 'green')}
      ${statCard('Update status', available ? 'Update available' : 'Up to date', available ? 'Ready to install' : 'You are on the latest release', available ? 'amber' : 'green')}
      ${statCard('Last checked', u.checkedAt ? esc(dateTimeNice(u.checkedAt)) : 'Not yet', u.checkedAt ? 'Release check completed' : 'Click “Check for updates”', 'purple')}
    </div>
    <div class="grid-2">
      <div class="card">
        <div class="card-head"><h2>Version details</h2>${badge(available ? 'Update available' : 'Up to date', available ? 'amber' : 'green')}</div>
        <div class="table-wrap"><table><tbody>
          <tr><th>Installed version</th><td><strong id="updateInstalledVersion">v${esc(u.installedVersion)}</strong></td></tr>
          <tr><th>Latest version</th><td><strong id="updateLatestVersion">v${esc(u.latestVersion)}</strong>${u.releaseName ? ' · ' + esc(u.releaseName) : ''}</td></tr>
          <tr><th>Release tag</th><td><code>${esc(u.releaseTag || '—')}</code></td></tr>
          <tr><th>Published</th><td>${esc(dateNice(u.publishedAt))}</td></tr>
          <tr><th>Channel</th><td>${badge('Stable', 'teal')} · PHP 8.2+ · MySQL 8.0+</td></tr>
          <tr><th>Last checked</th><td>${u.checkedAt ? esc(dateTimeNice(u.checkedAt)) : 'Not checked yet'}</td></tr>
          <tr><th>Demo mode</th><td>${badge('Simulated', 'purple')} · no network requests</td></tr>
        </tbody></table></div>
        <div class="actions" style="margin-top:12px">
          ${available ? `<button class="btn success" id="updateInstallBtn" onclick="openUpdateModal()">⬆ Install v${esc(u.latestVersion)}</button>` : ''}
          <button class="btn secondary" onclick="checkForUpdates()"${checking ? ' disabled' : ''}>${checking ? 'Checking…' : 'Check for updates'}</button>
        </div>
        <div class="hint" style="margin-top:8px">Installing simulates downloading, backup, file replacement and health checks, then records an audit entry.</div>
      </div>
      <div class="card">
        <div class="card-head"><h2>What's new in v${esc(u.latestVersion)}</h2>${badge(u.releaseTag || 'Release', 'blue')}</div>
        <ul class="update-notes">${UPDATE_RELEASE_NOTES.map(note => `<li>${esc(note)}</li>`).join('')}</ul>
        <div class="update-callout"><strong>Preview of the real update feature.</strong> In the production PHP app this centre tracks the latest GitHub commit (SHA), shows release notes and applies updates with a verified backup and rollback path. Here the version numbers are mock values and everything is local and reversible via <em>Reset Demo</em>.</div>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h2>Update history <span class="count">${history.length}</span></h2><span class="muted">Stored in demo state</span></div>
      <div class="table-wrap"><table><thead><tr><th>Version</th><th>Previous</th><th>Installed</th><th>By</th><th>Note</th></tr></thead><tbody>${historyRows}</tbody></table></div>
    </div>
    <div class="card">
      <h2>How updates work</h2>
      <ol class="checklist">
        <li><strong>Check:</strong> compare the installed version with the latest stable release (simulated locally in this demo; the production updater tracks GitHub commit SHAs).</li>
        <li><strong>Review:</strong> confirm the version jump and read the release notes before installing.</li>
        <li><strong>Install:</strong> download, verify, back up, apply files and run migrations with progress feedback.</li>
        <li><strong>Verify:</strong> health checks run and the result is written to the audit trail; demo data is preserved.</li>
      </ol>
      <div class="hint" style="margin-top:8px">This module only changes demo state; the real updater is a separate production feature.</div>
    </div>`;
}

/* ---------- navigation & rendering ---------- */
const NAV = [
  { group: 'Overview', items: [
    { id: 'dashboard', label: 'Dashboard', icon: '📊' },
    { id: 'profile', label: 'My Profile', icon: '👤' }
  ]},
  { group: 'Academics', items: [
    { id: 'students', label: 'Students', icon: '🎓', roles: ['Admin', 'Teacher'] },
    { id: 'teachers', label: 'Teachers', icon: '🧑‍🏫', roles: ['Admin'] },
    { id: 'parents', label: 'Parents & Guardians', icon: '👪', roles: ['Admin'] },
    { id: 'classes', label: 'Classes & Sections', icon: '🏫', roles: ['Admin', 'Teacher'] },
    { id: 'curriculums', label: 'Curriculums', icon: '📚', roles: ['Admin'] },
    { id: 'subjects', label: 'Subjects', icon: '📘', roles: ['Admin', 'Teacher'] },
    { id: 'attendance', label: 'Attendance', icon: '🗓️' },
    { id: 'exams', label: 'Exams & Results', icon: '📝', roles: ['Admin', 'Teacher'] },
    { id: 'results', label: 'My Results', icon: '🏅', roles: ['Student', 'Parent'] },
    { id: 'report-cards', label: 'Report Cards', icon: '🧾' },
    { id: 'fees', label: 'Fees & Payments', icon: '💳', roles: ['Admin', 'Student', 'Parent'] },
    { id: 'events', label: 'Events & Calendar', icon: '📅' }
  ]},
  { group: 'CRM & Communication', items: [
    { id: 'surveys', label: 'Surveys & Stats', icon: '📋' },
    { id: 'messages', label: 'Messages', icon: '✉️', count: unreadMessageCount },
    { id: 'announcements', label: 'Announcements', icon: '📢' },
    { id: 'bulk-email', label: 'Bulk Email', icon: '📧', roles: ['Admin'] },
    { id: 'templates', label: 'Email Templates', icon: '📄', roles: ['Admin'] },
    { id: 'tickets', label: 'Support Tickets', icon: '🎫', count: ticketBadgeCount },
    { id: 'kb', label: 'Knowledge Base', icon: '📖' },
    { id: 'feedback', label: 'Feedback', icon: '💬' }
  ]},
  { group: 'Administration', items: [
    { id: 'users', label: 'Users & Roles', icon: '👥', roles: ['Admin'] },
    { id: 'reports', label: 'Reports & Analytics', icon: '📈' },
    { id: 'audit', label: 'Audit Trail', icon: '🧾', roles: ['Admin'] },
    { id: 'backup', label: 'Backup & Restore', icon: '💾', roles: ['Admin'] },
    { id: 'system-updates', label: 'System Updates', icon: '🔄', roles: ['Admin'], count: updateBadgeCount },
    { id: 'settings', label: 'Settings', icon: '⚙️', roles: ['Admin'] }
  ]},
  { group: 'About', items: [
    { id: 'screenshots', label: 'Real UI Screenshots', icon: '🖼️' },
    { id: 'deploy', label: 'Host for Your School', icon: '🚀' }
  ]}
];
const TAB_ALIASES = { 'report-card': 'report-cards', reportcard: 'report-cards', report_cards: 'report-cards', 'reports-cards': 'report-cards', updates: 'system-updates', update: 'system-updates', 'system-update': 'system-updates', 'software-updates': 'system-updates' };
function canonicalTab(tab) { return TAB_ALIASES[tab] || tab; }
function navItems() { return NAV.flatMap(g => g.items); }
function itemAllowed(item) { return !item.roles || item.roles.includes(state.role); }
function findNavItem(tab) { const id = canonicalTab(tab); return navItems().find(i => i.id === id); }
function navLabel(item) {
  if (!item) return '';
  if (item.id === 'attendance' && (state.role === 'Student' || state.role === 'Parent')) return 'My Attendance';
  if (item.id === 'fees' && (state.role === 'Student' || state.role === 'Parent')) return 'My Fees';
  return item.label;
}
function renderNav() {
  const nav = document.getElementById('nav');
  if (!nav) return;
  nav.innerHTML = NAV.map(g => {
    const items = g.items.filter(itemAllowed);
    if (!items.length) return '';
    return `<div class="nav-group-title">${esc(g.group)}</div>` + items.map(item => {
      let c = '';
      if (item.count) { const n = item.count(); if (n > 0) c = `<span class="nav-count">${n}</span>`; }
      return `<button class="nav-btn ${state.tab === item.id ? 'active' : ''}" onclick="go('${item.id}')"><span class="nav-label"><span>${item.icon}</span><span>${esc(navLabel(item))}</span></span>${c}</button>`;
    }).join('');
  }).join('');
}
function go(tab) {
  tab = canonicalTab(tab);
  const item = findNavItem(tab);
  if (!item || !itemAllowed(item)) { toast('That module is not available for your role.'); return; }
  state.tab = tab; save(); closeSidebar(); render(); window.scrollTo(0, 0);
}
function setRole(role) {
  if (!ROLES.includes(role)) return;
  state.role = role;
  Object.keys(editState).forEach(k => delete editState[k]);
  ui.attendance = { className: '', section: '', date: todayISO() };
  ui.exams.examId = null; ui.tickets.ticketId = null; ui.surveys.takeId = null; ui.fees.editFeeId = null;
  ui.reportCards = { studentId: null, year: '', term: '', termSet: false };
  cancelUpdateSimulation();
  const item = findNavItem(state.tab);
  if (!item || !itemAllowed(item)) state.tab = 'dashboard';
  save(); render(); toast('Viewing as ' + role);
}
function toggleSidebar() {
  const s = document.getElementById('sidebar'), o = document.getElementById('overlay');
  if (s) s.classList.toggle('open');
  if (o) o.classList.toggle('show');
}
function closeSidebar() {
  const s = document.getElementById('sidebar'), o = document.getElementById('overlay');
  if (s) s.classList.remove('open');
  if (o) o.classList.remove('show');
}
function renderPage(tab) {
  switch (tab) {
    case 'dashboard': return renderDashboard();
    case 'students': return renderResource('students');
    case 'teachers': return renderResource('teachers');
    case 'parents': return renderResource('parents');
    case 'classes': return renderResource('classes');
    case 'curriculums': return renderResource('curriculums');
    case 'subjects': return renderResource('subjects');
    case 'attendance': return renderAttendancePage();
    case 'exams': return renderExamsPage();
    case 'results': return renderResultsPage();
    case 'report-cards': return renderReportCardsPage();
    case 'fees': return renderFeesPage();
    case 'events': return renderResource('events');
    case 'surveys': return renderSurveysPage();
    case 'messages': return renderMessagesPage();
    case 'announcements': return renderResource('announcements');
    case 'bulk-email': return renderBulkEmailPage();
    case 'templates': return renderResource('templates');
    case 'tickets': return renderTicketsPage();
    case 'kb': return renderResource('kb');
    case 'feedback': return renderFeedbackPage();
    case 'users': return renderResource('users');
    case 'reports': return renderReportsPage();
    case 'audit': return renderAuditPage();
    case 'backup': return renderBackupPage();
    case 'system-updates': return renderUpdatesPage();
    case 'settings': return renderSettingsPage();
    case 'profile': return renderProfilePage();
    case 'screenshots': return renderScreenshotsPage();
    case 'deploy': return renderDeployPage();
    default: return renderDashboard();
  }
}
function render() {
  state.tab = canonicalTab(state.tab);
  const allowed = navItems().filter(itemAllowed).map(i => i.id);
  if (!allowed.includes(state.tab)) state.tab = 'dashboard';
  renderNav();
  const item = findNavItem(state.tab);
  document.getElementById('pageHeading').textContent = item ? navLabel(item) : 'Dashboard';
  document.getElementById('pageSub').textContent = `${state.role} workspace · ${state.settings.academicYear} · ${state.settings.term}`;
  const u = currentUser();
  const tr = document.getElementById('topbarRight');
  if (tr) tr.innerHTML = `<span class="muted">${esc(state.settings.academicYear)} · ${esc(state.settings.term)}</span><span class="user-chip">${esc(u.name || state.role)} · ${esc(state.role)}</span>`;
  const page = document.getElementById('page');
  if (page) page.innerHTML = renderPage(state.tab);
  const rs = document.getElementById('roleSelect');
  if (rs) {
    rs.innerHTML = ROLES.map(r => `<option value="${r}"${r === state.role ? ' selected' : ''}>${r}</option>`).join('');
    rs.value = state.role;
  }
  renderUpdateLayer();
  maybeAutoShowUpdatePrompt();
}
document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  closeSidebar();
  if (ui.updates.modal) closeUpdateModal();
  else if (ui.updates.prompt) dismissUpdatePrompt();
});
render();
if (migratedOnLoad) toast('Demo data upgraded to the full 60-student showcase dataset.');
