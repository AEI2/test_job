(() => {
  const year = document.getElementById('year');
  if (year) year.textContent = String(new Date().getFullYear());

  const gallery = document.getElementById('cat-gallery');
  if (gallery) {
    const urls = [
      'https://cataas.com/cat?width=500&height=500',
      'https://cataas.com/cat/cute?width=500&height=500',
      'https://cataas.com/cat/gif?width=500&height=500',
      'https://cataas.com/cat?width=500&height=500&filter=mono',
      'https://cataas.com/cat?width=500&height=500&filter=negate',
    ];

    urls.forEach((src, index) => {
      const figure = document.createElement('figure');
      figure.style.animationDelay = `${0.08 * index}s`;
      const img = document.createElement('img');
      img.src = `${src}${src.includes('?') ? '&' : '?'}r=${index}`;
      img.alt = `Кот ${index + 1}`;
      img.loading = 'lazy';
      figure.appendChild(img);
      gallery.appendChild(figure);
    });

    fetch('https://api.thecatapi.com/v1/images/search')
      .then((r) => (r.ok ? r.json() : Promise.reject()))
      .then((data) => {
        const url = data?.[0]?.url;
        if (!url) return;
        const figure = document.createElement('figure');
        figure.style.animationDelay = '0.4s';
        const img = document.createElement('img');
        img.src = url;
        img.alt = 'Кот из The Cat API';
        img.loading = 'lazy';
        figure.appendChild(img);
        gallery.appendChild(figure);
      })
      .catch(() => {});
  }

  const form = document.getElementById('contact-form');
  const statusEl = document.getElementById('form-status');
  const aiReply = document.getElementById('ai-reply');
  if (!form || !statusEl || !aiReply) return;

  const fields = ['name', 'phone', 'email', 'comment'];
  const phoneRe = /^\+7\(\d{3}\)\d{7}$/;
  const emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

  const apiBase = (() => {
    const path = window.location.pathname.replace(/\/+$/, '');
    if (path.endsWith('/public') || path.endsWith('/public/index.php') || path.endsWith('/index.php')) {
      return path.replace(/\/index\.php$/, '').replace(/\/$/, '');
    }
    return path === '' ? '' : path;
  })();

  /**
   * Normalize to +7(XXX)XXXXXXX
   * + keep, 7 keep, leading 8 → 7, parentheses auto
   */
  function formatPhone(raw) {
    const hadPlus = /^\s*\+/.test(raw);
    let digits = raw.replace(/\D/g, '');

    if (digits.startsWith('8')) {
      digits = '7' + digits.slice(1);
    }
    if (digits !== '' && !digits.startsWith('7')) {
      digits = '7' + digits;
    }
    digits = digits.slice(0, 11);

    if (digits === '') {
      return hadPlus ? '+' : '';
    }

    let out = '+' + digits[0];
    const rest = digits.slice(1);
    if (rest.length === 0) {
      return out;
    }

    out += '(' + rest.slice(0, Math.min(3, rest.length));
    if (rest.length >= 3) {
      out += ')' + rest.slice(3, 10);
    }

    return out;
  }

  function getValue(name) {
    const el = form.elements.namedItem(name);
    return el && 'value' in el ? String(el.value).trim() : '';
  }

  function setFieldError(name, message) {
    const input = form.elements.namedItem(name);
    const errorEl = document.getElementById(`error-${name}`);
    if (!input || !errorEl) return;

    if (message) {
      errorEl.textContent = message;
      errorEl.hidden = false;
      input.classList.add('is-invalid');
      input.setAttribute('aria-invalid', 'true');
    } else {
      errorEl.textContent = '';
      errorEl.hidden = true;
      input.classList.remove('is-invalid');
      input.removeAttribute('aria-invalid');
    }
  }

  function clearErrors() {
    fields.forEach((name) => setFieldError(name, ''));
  }

  function validateField(name) {
    const value = getValue(name);
    let message = '';

    switch (name) {
      case 'name':
        if (!value) message = 'Укажите имя.';
        else if (value.length < 2) message = 'Имя слишком короткое (минимум 2 символа).';
        else if (value.length > 120) message = 'Имя слишком длинное (максимум 120 символов).';
        break;
      case 'phone':
        if (!value) message = 'Укажите телефон.';
        else if (!phoneRe.test(value)) message = 'Введите телефон в формате +7(951)1234567.';
        break;
      case 'email':
        if (!value) message = 'Укажите email.';
        else if (!emailRe.test(value) || value.length > 190) message = 'Введите корректный email.';
        break;
      case 'comment':
        if (!value) message = 'Напишите комментарий.';
        else if (value.length < 5) message = 'Комментарий слишком короткий (минимум 5 символов).';
        else if (value.length > 5000) message = 'Комментарий слишком длинный (максимум 5000 символов).';
        break;
      default:
        break;
    }

    setFieldError(name, message);
    return message === '';
  }

  function validateForm() {
    let ok = true;
    fields.forEach((name) => {
      if (!validateField(name)) ok = false;
    });
    return ok;
  }

  const phoneInput = form.elements.namedItem('phone');
  if (phoneInput && 'addEventListener' in phoneInput) {
    phoneInput.addEventListener('input', () => {
      const formatted = formatPhone(phoneInput.value);
      phoneInput.value = formatted;
      if (phoneInput.classList.contains('is-invalid')) validateField('phone');
    });
    phoneInput.addEventListener('blur', () => {
      phoneInput.value = formatPhone(phoneInput.value);
      validateField('phone');
    });
    phoneInput.addEventListener('paste', (event) => {
      event.preventDefault();
      const text = (event.clipboardData || window.clipboardData).getData('text');
      phoneInput.value = formatPhone(text);
      if (phoneInput.classList.contains('is-invalid')) validateField('phone');
    });
  }

  fields.forEach((name) => {
    if (name === 'phone') return;
    const input = form.elements.namedItem(name);
    if (!input || !('addEventListener' in input)) return;
    input.addEventListener('blur', () => validateField(name));
    input.addEventListener('input', () => {
      if (input.classList.contains('is-invalid')) validateField(name);
    });
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    statusEl.textContent = '';
    statusEl.className = 'form-status';
    aiReply.hidden = true;
    aiReply.innerHTML = '';

    if (!validateForm()) {
      statusEl.textContent = 'Исправьте ошибки в форме.';
      statusEl.classList.add('is-err');
      const firstInvalid = form.querySelector('.is-invalid');
      if (firstInvalid) firstInvalid.focus();
      return;
    }

    const payload = {
      name: getValue('name'),
      phone: getValue('phone'),
      email: getValue('email'),
      comment: getValue('comment'),
    };

    const button = form.querySelector('button[type="submit"]');
    if (button) button.disabled = true;
    statusEl.textContent = 'Отправляем…';

    try {
      const response = await fetch(`${apiBase}/api/contact`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload),
      });

      const data = await response.json().catch(() => ({}));

      if (response.status === 429) {
        statusEl.textContent = data.message || 'Слишком много запросов. Попробуйте позже.';
        statusEl.classList.add('is-err');
        return;
      }

      if (response.status === 422) {
        clearErrors();
        const details = data.details || {};
        let focused = false;
        fields.forEach((name) => {
          if (details[name]) {
            setFieldError(name, details[name]);
            if (!focused) {
              const el = form.elements.namedItem(name);
              if (el && 'focus' in el) el.focus();
              focused = true;
            }
          }
        });
        statusEl.textContent = data.message || 'Проверьте поля формы.';
        statusEl.classList.add('is-err');
        return;
      }

      if (!response.ok) {
        statusEl.textContent = data.message || 'Не удалось отправить. Попробуйте ещё раз.';
        statusEl.classList.add('is-err');
        return;
      }

      clearErrors();
      statusEl.textContent = 'Готово! Сообщение принято.';
      statusEl.classList.add('is-ok');
      form.reset();

      if (data.ai?.suggestedReply) {
        aiReply.hidden = false;
        aiReply.innerHTML = `<strong>Черновик ответа (AI${data.aiAvailable ? '' : ', fallback'})</strong>${escapeHtml(data.ai.suggestedReply)}`;
      }
    } catch (err) {
      statusEl.textContent = 'Сеть недоступна. Проверьте соединение.';
      statusEl.classList.add('is-err');
    } finally {
      if (button) button.disabled = false;
    }
  });

  function escapeHtml(value) {
    return String(value)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;');
  }
})();
