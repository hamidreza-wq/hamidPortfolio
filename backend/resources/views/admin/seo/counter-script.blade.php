<script>
  // Live character counts: the field's own text, or the automatic text when it is empty.
  document.querySelectorAll('[data-count]').forEach((field) => {
    const counter = (field.closest('td') || field.closest('.field'))?.querySelector('[data-counter]');
    const limit = Number(field.dataset.count);
    const update = () => {
      const text = field.value.trim() || field.placeholder || '';
      if (!counter) return;
      counter.textContent = text.length + ' / ' + limit + (field.value.trim() ? '' : ' (automatic)');
      counter.classList.toggle('over', text.length > limit);
    };
    field.addEventListener('input', update);
    update();
  });
</script>
