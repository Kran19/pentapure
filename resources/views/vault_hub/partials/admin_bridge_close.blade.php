  </div>
</div>

@include('vault_hub.partials.modals')

<script>
  window.cvIsUppercaseTarget = function(el) {
    if (!el || el.readOnly || el.disabled) return false;
    if (typeof el.hasAttribute === 'function' && el.hasAttribute('data-no-uppercase')) return false;
    const tag = (el.tagName || '').toUpperCase();
    if (tag === 'TEXTAREA') return true;
    if (tag === 'INPUT') {
      const type = (el.type || 'text').toLowerCase();
      return type === 'text' || type === 'search';
    }
    return false;
  };

  window.cvApplyUppercaseValue = function(el) {
    if (!window.cvIsUppercaseTarget(el) || typeof el.value !== 'string') return;
    const upper = el.value.toUpperCase();
    if (el.value === upper) return;
    let start = null, end = null;
    const isFocused = document.activeElement === el;
    if (isFocused) {
      try { start = el.selectionStart; end = el.selectionEnd; } catch (err) {}
    }
    el.value = upper;
    if (isFocused && start !== null && end !== null && typeof el.setSelectionRange === 'function') {
      try { el.setSelectionRange(start, end); } catch (err) {}
    }
  };

  window.cvForceUppercaseForm = function(root) {
    if (!root || typeof root.querySelectorAll !== 'function') return;
    root.querySelectorAll('input, textarea').forEach(window.cvApplyUppercaseValue);
  };

  document.addEventListener('input', function(e) { window.cvApplyUppercaseValue(e.target); });
  document.addEventListener('change', function(e) { window.cvApplyUppercaseValue(e.target); });
  document.addEventListener('submit', function(e) { window.cvForceUppercaseForm(e.target); });
  document.addEventListener('DOMContentLoaded', function() { window.cvForceUppercaseForm(document); });
</script>
