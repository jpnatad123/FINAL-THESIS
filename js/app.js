document.addEventListener('DOMContentLoaded', () => {
  const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const cards = Array.from(document.querySelectorAll('.card-grid .card'));

  document.querySelectorAll('img.card-img').forEach((img) => {
    img.addEventListener('error', () => {
      if (img.dataset.fallbackApplied) return;
      img.dataset.fallbackApplied = 'true';
      img.src = 'https://images.unsplash.com/photo-1533055640609-24b498dfd74c?w=600';
      img.alt = 'Resource image unavailable';
    }, { once: true });
  });

  if (!prefersReducedMotion) {
    cards.forEach((card, index) => {
      card.style.opacity = '0';
      card.style.transform = 'translateY(8px)';
      card.style.transition = 'opacity .35s ease, transform .35s ease, box-shadow .18s ease, border-color .18s ease';

      requestAnimationFrame(() => {
        setTimeout(() => {
          card.style.opacity = '1';
          card.style.transform = '';
        }, 45 * index);
      });
    });
  }

  // Browse uses server-side filters via GET form; keep share form price toggle below.
});

  const shareType = document.getElementById('share-type');
  const priceField = document.getElementById('price-field');
  const priceInput = document.getElementById('share-price');
  if (shareType && priceField) {
    const syncSharePrice = () => {
      const selling = shareType.value === 'Sell';
      priceField.hidden = !selling;
      if (priceInput) {
        priceInput.required = selling;
        if (!selling) priceInput.value = '';
      }
    };
    shareType.addEventListener('change', syncSharePrice);
    syncSharePrice();
  }

  document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    toggle.addEventListener('click', () => {
      const field = toggle.closest('.password-field');
      const input = field && field.querySelector('input');
      if (!input) return;

      const showing = input.type === 'password';
      input.type = showing ? 'text' : 'password';
      toggle.setAttribute('aria-pressed', String(showing));
      toggle.setAttribute('aria-label', showing ? 'Hide password' : 'Show password');
    });
  });

  const adminNavLinks = Array.from(document.querySelectorAll('.admin-nav-link[href^="#"]'));
  if (adminNavLinks.length > 0) {
    const updateAdminNav = () => {
      const currentHash = window.location.hash || '#overview';
      const activeHash = currentHash === '#edit-listing' ? '#listings' : currentHash;
      adminNavLinks.forEach((link) => {
        const isCurrent = link.getAttribute('href') === activeHash;
        link.classList.toggle('is-active', isCurrent);
        if (isCurrent) {
          link.setAttribute('aria-current', 'page');
        } else {
          link.removeAttribute('aria-current');
        }
      });
    };

    window.addEventListener('hashchange', updateAdminNav);
    updateAdminNav();
  }
