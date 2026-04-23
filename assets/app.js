const wraps = document.querySelectorAll('.progress-wrap');
wraps.forEach((el) => {
  const percent = Number(el.dataset.percent || 0);
  const circle = el.querySelector('.ring-fill');
  if (!circle) return;
  const circumference = 2 * Math.PI * 52;
  const offset = circumference - (Math.min(Math.max(percent, 0), 100) / 100) * circumference;
  circle.style.strokeDasharray = `${circumference}`;
  circle.style.strokeDashoffset = `${offset}`;
});
