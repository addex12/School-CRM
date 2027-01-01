/* School CRM — full-featured static demo (GitHub Pages preview).
   Mirrors the PHP + MySQL modules: academics, attendance, exams, fees, CRM,
   surveys, tickets, messages, feedback, reports, audit/backup and role portals. */

const STORAGE_KEY = 'school_crm_demo_v2';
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
function ensureStateShape() {
  if (!state.update || typeof state.update !== 'object') state.update = defaultUpdateState();
  const defaults = defaultUpdateState();
  Object.keys(defaults).forEach(key => {
    if (state.update[key] === undefined || (state.update[key] === null && key !== 'checkedAt')) state.update[key] = defaults[key];
  });
  if (!Array.isArray(state.update.history)) state.update.history = defaults.history;
}

function seedState() {
  const users = [
    { id: 1, name: 'Adugna Gizaw', email: 'admin@school.edu', role: 'Admin', status: 'Active', dept: 'Administration' },
    { id: 2, name: 'Selamawit Bekele', email: 'selam.b@school.edu', role: 'Teacher', status: 'Active', dept: 'Mathematics' },
    { id: 3, name: 'Dawit Tadesse', email: 'dawit.t@school.edu', role: 'Teacher', status: 'Active', dept: 'Physics' },
    { id: 4, name: 'Hanna Tesfaye', email: 'hanna.t@school.edu', role: 'Student', status: 'Active', dept: 'Grade 11-A' },
    { id: 5, name: 'Yonas Girma', email: 'yonas.g@school.edu', role: 'Student', status: 'Active', dept: 'Grade 10-B' },
    { id: 6, name: 'Mekdes Alemu', email: 'mekdes.a@school.edu', role: 'Parent', status: 'Active', dept: 'Guardian' },
    { id: 7, name: 'Samuel Alemu', email: 'samuel.a@school.edu', role: 'Student', status: 'Active', dept: 'Grade 9-A' },
    { id: 8, name: 'Tsegaye Tesfaye', email: 'tsegaye.t@school.edu', role: 'Parent', status: 'Active', dept: 'Guardian' },
    { id: 9, name: 'Mariam Bekele', email: 'mariam.b@school.edu', role: 'Student', status: 'Active', dept: 'Grade 9-B' },
    { id: 10, name: 'Daniel Tesfaye', email: 'daniel.t@school.edu', role: 'Student', status: 'Active', dept: 'Grade 12-A' },
    { id: 11, name: 'Abebe Kebede', email: 'abebe.k@school.edu', role: 'Teacher', status: 'Active', dept: 'English' },
    { id: 12, name: 'Genet Assefa', email: 'genet.a@school.edu', role: 'Teacher', status: 'Active', dept: 'Chemistry' },
    { id: 13, name: 'Ruth Girma', email: 'ruth.g@school.edu', role: 'Student', status: 'Active', dept: 'Grade 10-A' },
    { id: 14, name: 'Dawit Haile', email: 'dawit.h@school.edu', role: 'Student', status: 'Inactive', dept: 'Grade 12-B' }
  ];
  const curriculums = [
    { id: 1, name: 'National Curriculum', levels: ['Kindergarten', 'Primary', 'Secondary', 'High School'], description: 'Ethiopian national school curriculum' },
    { id: 2, name: 'STEM Track', levels: ['Grades 9-12'], description: 'Science, Technology, Engineering and Mathematics track' },
    { id: 3, name: 'Social Science', levels: ['Grades 9-12'], description: 'Social science track' }
  ];
  const classes = [
    { id: 1, name: 'Grade 9', curriculum: 'National Curriculum', level: 'High School', sections: ['A', 'B', 'C'] },
    { id: 2, name: 'Grade 10', curriculum: 'National Curriculum', level: 'High School', sections: ['A', 'B'] },
    { id: 3, name: 'Grade 11', curriculum: 'National Curriculum', level: 'High School', sections: ['A', 'B'] },
    { id: 4, name: 'Grade 12', curriculum: 'National Curriculum', level: 'High School', sections: ['A', 'B'] },
    { id: 5, name: 'Grade 8', curriculum: 'National Curriculum', level: 'Secondary', sections: ['A', 'B'] }
  ];
  const teachers = [
    { id: 1, userId: 2, name: 'Selamawit Bekele', email: 'selam.b@school.edu', qualification: 'BSc Mathematics', subject: 'Mathematics', phone: '+251911000001', status: 'Active' },
    { id: 2, userId: 3, name: 'Dawit Tadesse', email: 'dawit.t@school.edu', qualification: 'BSc Physics', subject: 'Physics', phone: '+251911000002', status: 'Active' },
    { id: 3, userId: 11, name: 'Abebe Kebede', email: 'abebe.k@school.edu', qualification: 'BA English', subject: 'English', phone: '+251911000003', status: 'Active' },
    { id: 4, userId: 12, name: 'Genet Assefa', email: 'genet.a@school.edu', qualification: 'MSc Chemistry', subject: 'Chemistry', phone: '+251911000004', status: 'Active' }
  ];
  const students = [
    { id: 1, userId: 4, name: 'Hanna Tesfaye', email: 'hanna.t@school.edu', className: 'Grade 11', section: 'A', enrollmentNo: 'ENR-011', status: 'Active', gender: 'Female', dob: '2009-05-12', address: 'Addis Ababa' },
    { id: 2, userId: 5, name: 'Yonas Girma', email: 'yonas.g@school.edu', className: 'Grade 10', section: 'B', enrollmentNo: 'ENR-010', status: 'Active', gender: 'Male', dob: '2010-02-20', address: 'Addis Ababa' },
    { id: 3, userId: 7, name: 'Samuel Alemu', email: 'samuel.a@school.edu', className: 'Grade 9', section: 'A', enrollmentNo: 'ENR-009', status: 'Active', gender: 'Male', dob: '2011-08-03', address: 'Addis Ababa' },
    { id: 4, userId: 9, name: 'Mariam Bekele', email: 'mariam.b@school.edu', className: 'Grade 9', section: 'B', enrollmentNo: 'ENR-012', status: 'Active', gender: 'Female', dob: '2011-01-15', address: 'Addis Ababa' },
    { id: 5, userId: 10, name: 'Daniel Tesfaye', email: 'daniel.t@school.edu', className: 'Grade 12', section: 'A', enrollmentNo: 'ENR-005', status: 'Active', gender: 'Male', dob: '2008-11-09', address: 'Addis Ababa' },
    { id: 6, userId: 13, name: 'Ruth Girma', email: 'ruth.g@school.edu', className: 'Grade 10', section: 'A', enrollmentNo: 'ENR-014', status: 'Active', gender: 'Female', dob: '2010-04-28', address: 'Addis Ababa' },
    { id: 7, userId: 14, name: 'Dawit Haile', email: 'dawit.h@school.edu', className: 'Grade 12', section: 'B', enrollmentNo: 'ENR-007', status: 'Inactive', gender: 'Male', dob: '2008-06-11', address: 'Addis Ababa' }
  ];
  const parents = [
    { id: 1, userId: 6, name: 'Mekdes Alemu', email: 'mekdes.a@school.edu', phone: '+251911000010', occupation: 'Teacher', children: [2, 3] },
    { id: 2, userId: 8, name: 'Tsegaye Tesfaye', email: 'tsegaye.t@school.edu', phone: '+251911000011', occupation: 'Accountant', children: [1, 5] }
  ];
  const subjects = [
    { id: 1, name: 'Mathematics', code: 'MATH', description: 'Mathematics', classes: ['Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'], teacherId: 1 },
    { id: 2, name: 'Physics', code: 'PHY', description: 'Physics', classes: ['Grade 10', 'Grade 11', 'Grade 12'], teacherId: 2 },
    { id: 3, name: 'English', code: 'ENG', description: 'English language and literature', classes: ['Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'], teacherId: 3 },
    { id: 4, name: 'Chemistry', code: 'CHEM', description: 'Chemistry', classes: ['Grade 10', 'Grade 11', 'Grade 12'], teacherId: 4 },
    { id: 5, name: 'Biology', code: 'BIO', description: 'Biology', classes: ['Grade 9', 'Grade 10'], teacherId: 2 },
    { id: 6, name: 'Information Technology', code: 'IT', description: 'Computer and IT skills', classes: ['Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'], teacherId: 3 },
    { id: 7, name: 'Civic Education', code: 'CIV', description: 'Civics and ethical education', classes: ['Grade 9', 'Grade 10'], teacherId: 3 },
    { id: 8, name: 'Amharic', code: 'AMH', description: 'Amharic language', classes: ['Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'], teacherId: 3 },
    { id: 9, name: 'Geography', code: 'GEO', description: 'Geography', classes: ['Grade 9', 'Grade 10'], teacherId: 1 },
    { id: 10, name: 'History', code: 'HIS', description: 'History', classes: ['Grade 11', 'Grade 12'], teacherId: 3 },
    { id: 11, name: 'Physical Education', code: 'PE', description: 'Physical education and sport', classes: ['Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'], teacherId: 2 },
    { id: 12, name: 'Business', code: 'BUS', description: 'Business and entrepreneurship', classes: ['Grade 11', 'Grade 12'], teacherId: 1 }
  ];
  const attendance = [];
  const today = todayISO(), yesterday = addDaysISO(-1);
  let aid = 1;
  const dayRecords = {
    [today]: { 1: 'present', 2: 'late', 3: 'present', 4: 'absent', 5: 'present', 6: 'present', 7: 'present' },
    [yesterday]: { 1: 'present', 2: 'present', 3: 'absent', 4: 'present', 5: 'late', 6: 'present' }
  };
  Object.keys(dayRecords).forEach(date => {
    Object.keys(dayRecords[date]).forEach(sid => {
      const st = students.find(s => s.id === Number(sid));
      if (!st) return;
      attendance.push({ id: aid++, studentId: st.id, className: st.className, section: st.section, date, status: dayRecords[date][sid], remarks: '' });
    });
  });
  const exams = [
    { id: 1, name: 'Midterm Mathematics', type: 'Midterm', className: 'Grade 10', section: '', subjectId: 1, date: addDaysISO(-5), maxMarks: 100, term: 'Term 1', year: '2026/2027' },
    { id: 2, name: 'Physics Quiz 1', type: 'Quiz', className: 'Grade 11', section: 'A', subjectId: 2, date: addDaysISO(-2), maxMarks: 50, term: 'Term 1', year: '2026/2027' },
    { id: 3, name: 'English Midterm', type: 'Midterm', className: 'Grade 9', section: 'A', subjectId: 3, date: addDaysISO(-7), maxMarks: 100, term: 'Term 1', year: '2026/2027' },
    { id: 4, name: 'Mathematics Assignment 1', type: 'Assignment', className: 'Grade 9', section: 'A', subjectId: 1, date: addDaysISO(-10), maxMarks: 20, term: 'Term 1', year: '2026/2027' },
    { id: 5, name: 'Final Physics', type: 'Final', className: 'Grade 12', section: 'A', subjectId: 2, date: addDaysISO(14), maxMarks: 100, term: 'Term 2', year: '2026/2027' }
  ];
  const results = [
    { id: 1, examId: 1, studentId: 2, marks: 84, grade: 'B', remarks: 'Good progress' },
    { id: 2, examId: 1, studentId: 6, marks: 72, grade: 'C', remarks: 'Needs more practice' },
    { id: 3, examId: 2, studentId: 1, marks: 44, grade: 'A', remarks: 'Excellent' },
    { id: 4, examId: 3, studentId: 3, marks: 65, grade: 'D', remarks: 'Improve writing' },
    { id: 5, examId: 4, studentId: 3, marks: 18, grade: 'A', remarks: '' },
    { id: 6, examId: 5, studentId: 5, marks: 78, grade: 'C', remarks: '' }
  ];
  const feeStructures = [
    { id: 1, className: 'Grade 9', name: 'Tuition', amount: 5500, term: 'Term 1', year: '2026/2027', dueDate: addDaysISO(20) },
    { id: 2, className: 'Grade 10', name: 'Tuition', amount: 6000, term: 'Term 1', year: '2026/2027', dueDate: addDaysISO(20) },
    { id: 3, className: 'Grade 11', name: 'Tuition', amount: 6500, term: 'Term 1', year: '2026/2027', dueDate: addDaysISO(20) },
    { id: 4, className: 'Grade 12', name: 'Tuition', amount: 7000, term: 'Term 1', year: '2026/2027', dueDate: addDaysISO(20) },
    { id: 5, className: 'Grade 9', name: 'Lab Fee', amount: 800, term: 'Term 1', year: '2026/2027', dueDate: addDaysISO(25) },
    { id: 6, className: 'Grade 10', name: 'Lab Fee', amount: 900, term: 'Term 1', year: '2026/2027', dueDate: addDaysISO(25) },
    { id: 7, className: 'Grade 11', name: 'Lab Fee', amount: 1000, term: 'Term 1', year: '2026/2027', dueDate: addDaysISO(25) },
    { id: 8, className: 'Grade 12', name: 'Lab Fee', amount: 1100, term: 'Term 1', year: '2026/2027', dueDate: addDaysISO(25) }
  ];
  const payments = [
    { id: 1, studentId: 1, feeId: 3, amount: 3000, date: addDaysISO(-10), year: '2026/2027', method: 'Cash', reference: '', receipt: 'RCPT-1001', notes: '' },
    { id: 2, studentId: 2, feeId: 2, amount: 4000, date: addDaysISO(-8), year: '2026/2027', method: 'Telebirr', reference: 'TB-8821', receipt: 'RCPT-1002', notes: '' },
    { id: 3, studentId: 3, feeId: 1, amount: 2500, date: addDaysISO(-12), year: '2026/2027', method: 'CBE Birr', reference: 'CB-2210', receipt: 'RCPT-1003', notes: '' },
    { id: 4, studentId: 4, feeId: 1, amount: 6300, date: addDaysISO(-20), year: '2026/2027', method: 'Cash', reference: '', receipt: 'RCPT-1004', notes: 'Paid in full' },
    { id: 5, studentId: 5, feeId: 4, amount: 3500, date: addDaysISO(-5), year: '2026/2027', method: 'Bank transfer', reference: 'BK-9077', receipt: 'RCPT-1005', notes: '' },
    { id: 6, studentId: 6, feeId: 2, amount: 1000, date: addDaysISO(-3), year: '2026/2027', method: 'Cash', reference: '', receipt: 'RCPT-1006', notes: '' }
  ];
  const events = [
    { id: 1, title: 'Parent-Teacher Conference', startDate: addDaysISO(2), endDate: addDaysISO(2), description: 'Term 1 parent-teacher meetings for all classes.' },
    { id: 2, title: 'Science Fair', startDate: addDaysISO(7), endDate: addDaysISO(7), description: 'Student projects and demonstrations in the main hall.' },
    { id: 3, title: 'Midterm Exams Begin', startDate: addDaysISO(14), endDate: addDaysISO(18), description: 'Midterm examination week.' },
    { id: 4, title: 'Sports Day', startDate: addDaysISO(-5), endDate: addDaysISO(-5), description: 'Inter-house athletics competition.' },
    { id: 5, title: 'Staff Meeting', startDate: addDaysISO(1), endDate: addDaysISO(1), description: 'Weekly staff planning meeting.' }
  ];
  const surveys = [
    { id: 1, title: 'Term 2 Teaching & Lab Quality Survey', description: 'Help us improve teaching quality and lab facilities.', target: 'Student', category: 'Teaching', active: true, responses: 142, total: 180, questions: ['How would you rate the teaching quality this term?', 'Do you have enough lab time?', 'What should improve most?'], taken: [] },
    { id: 2, title: 'Parent-Teacher Conference Feedback', description: 'Tell us how the conference worked for you.', target: 'Parent', category: 'Community', active: true, responses: 96, total: 120, questions: ['Was the conference well organized?', 'Did you get useful feedback about your child?'], taken: [] },
    { id: 3, title: 'Curriculum Digital Tools Readiness', description: 'Teacher readiness for digital tools.', target: 'Teacher', category: 'IT', active: false, responses: 34, total: 36, questions: ['Which tools do you use weekly?', 'What training do you need?'], taken: [] },
    { id: 4, title: 'Student Wellbeing Check-in', description: 'A short anonymous wellbeing check-in.', target: 'Student', category: 'Wellbeing', active: true, responses: 58, total: 170, questions: ['How are you feeling this term?', 'Is there anything the school can do to support you?'], taken: [] },
    { id: 5, title: 'School Communication Feedback', description: 'How can we communicate better?', target: 'All', category: 'Communication', active: true, responses: 24, total: 80, questions: ['Which channel works best for you?', 'What information is missing?'], taken: [] }
  ];
  const tickets = [
    { id: 1, subject: 'Projector calibration needed in Lab 3', message: 'The projector image is washed out in Lab 3.', priority: 'High', status: 'open', requesterId: 3, requesterName: 'Dawit Tadesse', requesterRole: 'Teacher', createdAt: addDaysISO(-2), replies: [{ author: 'Adugna Gizaw', role: 'Admin', message: 'Technician scheduled for tomorrow.', at: addDaysISO(-1) }] },
    { id: 2, subject: 'Parent portal login link expired', message: 'The login link in the email has expired.', priority: 'Medium', status: 'in_progress', requesterId: 6, requesterName: 'Mekdes Alemu', requesterRole: 'Parent', createdAt: addDaysISO(-3), replies: [] },
    { id: 3, subject: 'Grade 11 schedule update request', message: 'Please update the timetable for Grade 11-A.', priority: 'Low', status: 'resolved', requesterId: 4, requesterName: 'Hanna Tesfaye', requesterRole: 'Student', createdAt: addDaysISO(-6), replies: [{ author: 'Adugna Gizaw', role: 'Admin', message: 'Timetable updated and republished.', at: addDaysISO(-5) }] },
    { id: 4, subject: 'Fee receipt correction', message: 'My receipt shows the wrong payment date.', priority: 'Medium', status: 'open', requesterId: 5, requesterName: 'Yonas Girma', requesterRole: 'Student', createdAt: addDaysISO(-1), replies: [] },
    { id: 5, subject: 'Survey access for new teacher', message: 'Please enable survey access for the new teacher account.', priority: 'Low', status: 'open', requesterId: 2, requesterName: 'Selamawit Bekele', requesterRole: 'Teacher', createdAt: addDaysISO(-1), replies: [] }
  ];
  const announcements = [
    { id: 1, title: 'Midterm Exam Timetable Published', audience: 'All', date: addDaysISO(-1), body: 'Students and parents can review the updated exam timetable and rooms from the dashboard.' },
    { id: 2, title: 'Teacher Gradebook Submission Reminder', audience: 'Teacher', date: addDaysISO(-2), body: 'Please finalize Term 1 continuous assessment scores by Friday 5:00 PM.' },
    { id: 3, title: 'Fee Payment Deadline', audience: 'Parent', date: todayISO(), body: 'Term 1 fees are due within 20 days. Payments can be recorded at the school office.' },
    { id: 4, title: 'Science Fair Volunteers Wanted', audience: 'Student', date: addDaysISO(-3), body: 'Sign up with your science teacher to present a project at the Science Fair.' }
  ];
  const messages = [
    { id: 1, fromId: 2, toId: 1, subject: 'Term 1 grade submission reminder', body: 'Please remind teachers to submit Term 1 marks.', date: addDaysISO(-1) + 'T09:00:00', read: false },
    { id: 2, fromId: 1, toId: 2, subject: 'Please update Grade 10 marks', body: 'Grade 10 mathematics marks are still missing.', date: addDaysISO(-2) + 'T14:30:00', read: true },
    { id: 3, fromId: 2, toId: 4, subject: 'Great improvement in mathematics', body: 'Keep up the good work in mathematics this term.', date: addDaysISO(-3) + 'T11:15:00', read: false },
    { id: 4, fromId: 1, toId: 6, subject: 'Fee payment receipt', body: 'Your fee payment has been recorded. Thank you.', date: addDaysISO(-4) + 'T16:00:00', read: false },
    { id: 5, fromId: 6, toId: 1, subject: 'Question about parent portal', body: 'How can I see my child\'s attendance history?', date: addDaysISO(-5) + 'T08:20:00', read: true },
    { id: 6, fromId: 5, toId: 2, subject: 'Physics quiz question', body: 'Could you explain the last question on the quiz?', date: addDaysISO(-1) + 'T10:10:00', read: false }
  ];
  const feedback = [
    { id: 1, fromName: 'Hanna Tesfaye', fromRole: 'Student', userId: 4, subject: 'More lab practice', message: 'We would like more practical sessions in physics.', rating: 4, status: 'open', reply: '', createdAt: addDaysISO(-2) },
    { id: 2, fromName: 'Mekdes Alemu', fromRole: 'Parent', userId: 6, subject: 'Parent portal clarity', message: 'The parent portal is useful; please add attendance summaries.', rating: 5, status: 'resolved', reply: 'Thank you for the suggestion — attendance summaries are now available.', createdAt: addDaysISO(-5) },
    { id: 3, fromName: 'Dawit Tadesse', fromRole: 'Teacher', userId: 3, subject: 'Add bulk grade export', message: 'A CSV export for exam marks would save time.', rating: 4, status: 'open', reply: '', createdAt: addDaysISO(-1) }
  ];
  const kb = [
    { id: 1, title: 'How to reset your password', category: 'Account', content: 'Use the Forgot Password link on the login page and follow the instructions sent to your email.' },
    { id: 2, title: 'Submitting a support ticket', category: 'Support', content: 'Open Contact, describe the issue, choose a priority, and submit. You can reply to updates from the ticket page.' },
    { id: 3, title: 'Understanding fee statements', category: 'Fees', content: 'Fee statements show the total fees for your class, payments recorded and the remaining balance for the academic year.' },
    { id: 4, title: 'Using the survey builder', category: 'Surveys', content: 'Administrators can create surveys, target roles or all users, add questions and view participation statistics.' }
  ];
  const templates = [
    { id: 1, name: 'Welcome Email', subject: 'Welcome to {{school_name}}', body: 'Dear {{name}},\n\nWelcome to {{school_name}}. Your account is ready.\n\nRegards,\nAdministration' },
    { id: 2, name: 'Fee Reminder', subject: 'Fee payment reminder', body: 'Dear {{name}},\n\nThis is a friendly reminder that your fee balance is {{balance}}.\n\nRegards,\nAccounts Office' },
    { id: 3, name: 'Event Invitation', subject: 'You are invited: {{event_name}}', body: 'Dear {{name}},\n\nYou are invited to {{event_name}} on {{event_date}}.\n\nRegards,\nAdministration' }
  ];
  const audit = [
    { id: 1, time: new Date().toISOString(), user: 'System', role: 'Admin', action: 'Demo initialized', detail: 'Sample academic and CRM data loaded' },
    { id: 2, time: addDaysISO(-1) + 'T10:00:00', user: 'Adugna Gizaw', role: 'Admin', action: 'Exam created', detail: 'Midterm Mathematics' },
    { id: 3, time: addDaysISO(-1) + 'T09:00:00', user: 'Adugna Gizaw', role: 'Admin', action: 'Payment recorded', detail: 'RCPT-1006 for Ruth Girma' }
  ];
  return {
    __v: 2,
    role: 'Admin',
    tab: 'dashboard',
    settings: { siteName: 'Flipper International School', academicYear: '2026/2027', term: 'Term 1', currency: 'ETB', email: 'admin@flipperschool.edu', enableSurveys: true, enableNotifications: true, enableChat: true },
    users, curriculums, classes, subjects, teachers, parents, students, attendance, exams, results,
    feeStructures, payments, events, surveys, tickets, announcements, messages, feedback, kb, templates, audit, bulkEmails: [],
    update: defaultUpdateState()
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
let state = loadState() || seedState();
ensureStateShape();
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
    </div>`;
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
  const upcomingExams = state.exams.filter(e => classes.includes(e.className)).sort((a, b) => String(a.date).localeCompare(String(b.date)));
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
      ${statCard('Upcoming Exams', upcomingExams.filter(e => e.date >= today).length, 'For my classes', 'amber')}
    </div>
    <div class="grid-2">
      <div class="card"><h2>My subjects</h2>${subs.length ? `<div class="table-wrap"><table><thead><tr><th>Subject</th><th>Code</th><th>Classes</th></tr></thead><tbody>${subs.map(s => `<tr><td><strong>${esc(s.name)}</strong></td><td>${esc(s.code || '—')}</td><td>${(s.classes || []).map(c => `<span class="chip">${esc(c)}</span>`).join(' ')}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No subjects assigned.</div>'}</div>
      <div class="card"><h2>Upcoming exams</h2>${upcomingExams.length ? `<div class="table-wrap"><table><thead><tr><th>Exam</th><th>Class</th><th>Date</th></tr></thead><tbody>${upcomingExams.map(e => `<tr><td><strong>${esc(e.name)}</strong><div class="muted">${esc(e.type)}</div></td><td>${esc(e.className)}${e.section ? '-' + esc(e.section) : ''}</td><td>${esc(dateNice(e.date))}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">No exams.</div>'}</div>
    </div>
    <div class="grid-2">
      <div class="card"><h2>Upcoming events</h2>${upcoming.length ? `<ul class="event-list">${upcoming.map(e => `<li><div class="event-date">${esc(dateNice(e.startDate).replace(/,.*$/, ''))}</div><div><strong>${esc(e.title)}</strong><div class="muted">${esc(e.description || '')}</div></div></li>`).join('')}</ul>` : '<div class="empty">No upcoming events.</div>'}</div>
      <div class="card"><h2>Announcements</h2>${anns.length ? anns.map(a => `<div class="message-card"><div class="message-head"><strong>${esc(a.title)}</strong>${badge(a.audience, 'purple')}</div><div class="muted">${esc(dateNice(a.date))}</div><p style="margin:6px 0 0">${esc(a.body)}</p></div>`).join('') : '<div class="empty">No announcements.</div>'}</div>
    </div>`;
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
    <div class="card"><h2>Announcements</h2>${anns.length ? anns.map(a => `<div class="message-card"><div class="message-head"><strong>${esc(a.title)}</strong>${badge(a.audience, 'purple')}</div><div class="muted">${esc(dateNice(a.date))}</div><p style="margin:6px 0 0">${esc(a.body)}</p></div>`).join('') : '<div class="empty">No announcements.</div>'}</div>`;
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
  let marksHtml = '';
  if (selected) {
    const students = state.students.filter(s => s.className === selected.className && (!selected.section || s.section === selected.section));
    const resMap = new Map(state.results.filter(r => Number(r.examId) === Number(selected.id)).map(r => [Number(r.studentId), r]));
    marksHtml = `<div class="card"><div class="card-head"><h2>Enter Marks — ${esc(selected.name)} <span class="count">${students.length}</span></h2><button class="btn secondary small" onclick="ui.exams.examId=null; render()">Close</button></div><div class="muted" style="margin-bottom:8px">${esc(selected.className)}${selected.section ? ' / ' + esc(selected.section) : ''} · ${esc(subjectName(selected.subjectId))} · Max ${esc(selected.maxMarks)}</div>${students.length ? `<div class="table-wrap"><table><thead><tr><th>Student</th><th>Marks</th><th>Grade</th><th>Remarks</th></tr></thead><tbody>${students.map(s => { const r = resMap.get(Number(s.id)); return `<tr><td><strong>${esc(s.name)}</strong></td><td><input id="mark-${s.id}" type="number" min="0" max="${esc(selected.maxMarks)}" step="0.01" value="${r ? esc(r.marks) : ''}" placeholder="out of ${esc(selected.maxMarks)}"></td><td>${badge(r ? r.grade : '—', r && r.grade === 'F' ? 'red' : 'green')}</td><td><input id="remark-${s.id}" value="${esc(r ? r.remarks : '')}" placeholder="Optional remark"></td></tr>`; }).join('')}</tbody></table></div><div class="actions" style="margin-top:10px"><button class="btn success" onclick="saveExamMarks(${Number(selected.id)})">💾 Save &amp; Publish Results</button></div>` : '<div class="empty">No students in this class/section.</div>'}</div>`;
  }
  return `
    ${pageHead('Exams & Results', 'Create exams, enter marks and publish grades to the student portal.', `<button class="btn secondary small" onclick="go('subjects')">📘 Subjects</button>`)}
    ${state.role === 'Admin' ? `<div class="card"><h2>Create Exam</h2><form class="form-grid" onsubmit="saveExam(event)">${examFields.map(f => renderField(f, defaults[f.key] || '')).join('')}<div class="form-actions"><button class="btn success" type="submit">Create Exam</button></div></form></div>` : ''}
    <div class="card"><h2>Exams <span class="count">${exams.length}</span></h2>${exams.length ? `<div class="table-wrap"><table><thead><tr><th>Exam</th><th>Class</th><th>Subject</th><th>Date</th><th>Results</th><th>Average</th><th>Actions</th></tr></thead><tbody>${exams.map(e => { const rs = state.results.filter(r => Number(r.examId) === Number(e.id)); const avg = rs.length ? Math.round(rs.reduce((s, r) => s + Number(r.marks) / (Number(e.maxMarks) || 100) * 100, 0) / rs.length) + '%' : '—'; return `<tr><td><strong>${esc(e.name)}</strong><div class="muted">${esc(e.type)} · ${esc(e.term)} · ${esc(e.year)}</div></td><td>${esc(e.className)}${e.section ? ' / ' + esc(e.section) : ''}</td><td>${esc(subjectName(e.subjectId))}</td><td>${esc(dateNice(e.date))}</td><td>${badge(rs.length + ' entered', 'blue')}</td><td>${avg}</td><td><div class="actions"><button class="btn secondary small" onclick="openExam(${Number(e.id)})">Marks</button>${state.role === 'Admin' ? `<button class="btn danger small" onclick="deleteExam(${Number(e.id)})">Delete</button>` : ''}</div></td></tr>`; }).join('')}</tbody></table></div>` : '<div class="empty">No exams yet.</div>'}</div>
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
  const classBars = state.classes.filter(c => scopeClasses.includes(c.name)).map(c => ({ label: c.name, value: state.students.filter(s => s.className === c.name).length, max: Math.max(1, state.students.length), color: 'blue' }));
  const examBars = state.exams.filter(e => scopeClasses.includes(e.className)).map(e => { const rs = state.results.filter(r => Number(r.examId) === Number(e.id)); const avg = rs.length ? Math.round(rs.reduce((s, r) => s + Number(r.marks) / (Number(e.maxMarks) || 100) * 100, 0) / rs.length) : 0; return { label: e.name, value: avg, max: 100, display: avg + '%', color: 'purple' }; });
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
      <div class="card"><h2>Exam averages</h2>${barList(examBars)}</div>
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
    state = obj;
    ensureStateShape();
    cancelUpdateSimulation();
    ui.reportCards = { studentId: null, year: '', term: '', termSet: false };
    save(); render(); toast('Demo data imported.');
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
    subjectRows, assessedSubjects, unassessedSubjects, attCounts, attTotal, attRate, attRows, strengths, focus, standing: reportStanding(overall)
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
function reportProgressSvg(rows) {
  const width = 680, height = 252, padL = 34, padR = 16, padT = 28, padB = 62;
  const plotW = width - padL - padR, plotH = height - padT - padB;
  const count = rows.length;
  if (!count) return '';
  const band = plotW / count;
  const barW = count === 1 ? 42 : Math.min(34, Math.max(10, (band - 18) / 2 - 4));
  const gap = 6;
  let svg = `<svg class="rc-chart" viewBox="0 0 ${width} ${height}" role="img" aria-label="Student marks compared with class averages across exams" preserveAspectRatio="xMidYMid meet">`;
  [0, 25, 50, 75, 100].forEach(value => {
    const y = padT + plotH - value / 100 * plotH;
    svg += `<line x1="${padL}" y1="${y.toFixed(1)}" x2="${width - padR}" y2="${y.toFixed(1)}" stroke="#e2e8f0" stroke-width="1"${value ? ' stroke-dasharray="3 4"' : ''}/>`;
    svg += `<text x="${padL - 8}" y="${(y + 3.5).toFixed(1)}" text-anchor="end" font-size="10" fill="#64748b">${value}</text>`;
  });
  svg += `<line x1="${padL}" y1="${padT + plotH}" x2="${width - padR}" y2="${padT + plotH}" stroke="#cbd5e1" stroke-width="1"/>`;
  const points = [];
  rows.forEach((row, index) => {
    const center = padL + band * (index + 0.5);
    const studentPct = Math.max(0, Math.min(100, row.pct));
    const studentX = center - gap / 2 - barW;
    const studentH = Math.max(2, studentPct / 100 * plotH);
    const studentY = padT + plotH - studentH;
    svg += `<rect x="${studentX.toFixed(1)}" y="${studentY.toFixed(1)}" width="${barW.toFixed(1)}" height="${studentH.toFixed(1)}" rx="3" fill="#2563eb"><title>${esc(row.exam.name)}: ${fmtPct(row.pct)}</title></rect>`;
    if (row.classAvg != null) {
      const classPct = Math.max(0, Math.min(100, row.classAvg));
      const classX = center + gap / 2;
      const classH = Math.max(1, classPct / 100 * plotH);
      const classY = padT + plotH - classH;
      svg += `<rect x="${classX.toFixed(1)}" y="${classY.toFixed(1)}" width="${barW.toFixed(1)}" height="${classH.toFixed(1)}" rx="3" fill="#cbd5e1"><title>${esc(row.exam.name)} class average: ${fmtPct(row.classAvg)}</title></rect>`;
    }
    svg += `<text x="${(studentX + barW / 2).toFixed(1)}" y="${(studentY - 6).toFixed(1)}" text-anchor="middle" font-size="10.5" font-weight="700" fill="#1e3a8a">${fmtPct(row.pct)}</text>`;
    points.push({ x: studentX + barW / 2, y: studentY });
    const subjectLabel = truncateText(subjectName(row.exam.subjectId), 13);
    const dateLabel = dateNice(row.exam.date).replace(/, \d{4}$/, '');
    const typeLabel = truncateText((row.exam.type || 'Exam') + (row.exam.section ? ' · ' + row.exam.section : ''), 15);
    svg += `<text x="${center.toFixed(1)}" y="${(padT + plotH + 17).toFixed(1)}" text-anchor="middle" font-size="9.5" font-weight="600" fill="#475569">${esc(subjectLabel)}</text>`;
    svg += `<text x="${center.toFixed(1)}" y="${(padT + plotH + 30).toFixed(1)}" text-anchor="middle" font-size="9" fill="#64748b">${esc(typeLabel)}</text>`;
    svg += `<text x="${center.toFixed(1)}" y="${(padT + plotH + 43).toFixed(1)}" text-anchor="middle" font-size="9" fill="#94a3b8">${esc(dateLabel)}</text>`;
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
  return `<div class="card rc-section" id="rc-progress">
    <div class="card-head"><h2>📈 Progress across exams</h2><div class="rc-legend"><span><i class="rc-swatch blue"></i> Student</span><span><i class="rc-swatch grey"></i> Class average</span></div></div>
    ${d.rows.length ? `<div class="rc-chart-wrap">${reportProgressSvg(d.rows)}</div><div class="muted">${esc(reportPeriodLabel(d.year, d.term))} · ${d.rows.length} published exam${d.rows.length === 1 ? '' : 's'} · each bar shows the percentage of that exam's maximum marks.</div>` : '<div class="empty">No published exams in this period yet.</div>'}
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
  if (top) text += ` The strongest result is ${top.subject.name} at ${fmtPct(top.avg)} (grade ${grade(top.avg)}), ${reportDeltaText(top.avg, top.classAvg)}.`;
  if (focus) text += ` ${focus.subject.name} needs the most attention at ${fmtPct(focus.avg)} (grade ${grade(focus.avg)}), ${reportDeltaText(focus.avg, focus.classAvg)}; short, regular practice and a check-in with the subject teacher are recommended.`;
  else if (d.assessedSubjects.length) text += ' No subject is currently flagged for concern, so continuing the current study routine is encouraged.';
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
