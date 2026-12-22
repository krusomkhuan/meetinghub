document.addEventListener('submit', (ev) => {
  const message = ev.submitter?.dataset.confirm || ev.target.dataset.confirm;
  if (message && !confirm(message)) ev.preventDefault();
});
document.querySelectorAll('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));
// ปุ่มรูปตาสำหรับแสดงหรือซ่อนรหัสผ่าน
document.querySelectorAll('input[type="password"]').forEach((el) => {
  const box = document.createElement('div');
  box.className = 'password-box' + (el.classList.contains('mb-3') ? ' mb-3' : '');
  el.classList.remove('mb-3');
  el.before(box);
  box.append(el);
  const btn = document.createElement('button');
  btn.type = 'button';
  const render = () => {
    const hidden = el.type === 'password';
    btn.innerHTML = `<i class="bi bi-eye${hidden ? '' : '-slash'}"></i>`;
    btn.setAttribute('aria-label', hidden ? 'แสดงรหัสผ่าน' : 'ซ่อนรหัสผ่าน');
  };
  btn.addEventListener('click', () => { el.type = el.type === 'password' ? 'text' : 'password'; render(); });
  el.form.addEventListener('submit', () => { el.type = 'password'; render(); });
  render();
  box.append(btn);
});
// ไม่เลื่อนแบนเนอร์เอง ถ้าผู้ใช้ตั้งเครื่องให้ลดการเคลื่อนไหว
if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
  document.querySelectorAll('[data-bs-ride]').forEach((el) => el.removeAttribute('data-bs-ride'));
}
