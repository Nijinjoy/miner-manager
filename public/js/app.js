// Small progressive enhancements. Every page works without JavaScript.
document.addEventListener('DOMContentLoaded', () => {
  // Copy buttons: <button data-copy="text">
  document.querySelectorAll('[data-copy]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      try {
        await navigator.clipboard.writeText(btn.dataset.copy);
        const label = btn.textContent;
        btn.textContent = 'Copied';
        setTimeout(() => (btn.textContent = label), 1500);
      } catch (e) { /* clipboard blocked: user can still select the text */ }
    });
  });

  // Avatar picker: show the chosen file name and a local preview before upload.
  const input = document.getElementById('avatar-input');
  if (input) {
    input.addEventListener('change', () => {
      const file = input.files[0];
      if (!file) return;
      document.getElementById('avatar-filename').textContent = file.name;
      document.getElementById('avatar-submit').disabled = false;
      const preview = document.getElementById('avatar-preview');
      if (preview && file.type.startsWith('image/')) {
        const img = document.createElement('img');
        img.className = 'avatar lg';
        img.alt = 'Preview';
        img.src = URL.createObjectURL(file);
        preview.replaceChildren(img);
      }
    });
  }

  // Only digits in 6-digit code fields.
  document.querySelectorAll('input.code').forEach((el) => {
    el.addEventListener('input', () => { el.value = el.value.replace(/\D/g, '').slice(0, 6); });
  });
});
