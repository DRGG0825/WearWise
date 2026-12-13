async function toggleWishlist(event, form) {
  event.preventDefault();
  const button = form.querySelector('.heart');
  const id = form.querySelector('input[name="id"]')?.value;
  if (!button || !id || button.disabled) return false;

  const wasSaved = button.classList.contains('saved');
  button.disabled = true;
  try {
    const requestData = new FormData(form);
    requestData.set('async', '1');
    const endpoint = new URL(form.getAttribute('action') || 'actions.php', window.location.href);
    const response = await fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
      body: requestData,
    });
    if (!response.ok) throw new Error(`Wishlist update failed (${response.status})`);

    const result = await response.json();
    document.querySelectorAll('.heart-form').forEach((matchingForm) => {
      if (matchingForm.querySelector('input[name="id"]')?.value !== String(result.id)) return;
      const matchingButton = matchingForm.querySelector('.heart');
      matchingButton.classList.toggle('saved', result.saved);
      matchingButton.textContent = result.saved ? '♥' : '♡';
      matchingButton.setAttribute('aria-pressed', String(result.saved));
      if (typeof matchingButton.animate === 'function') {
        matchingButton.animate(
          [{ transform: 'scale(.8)' }, { transform: 'scale(1.25)' }, { transform: 'scale(1)' }],
          { duration: 300, easing: 'cubic-bezier(.2,.9,.25,1.35)' },
        );
      }
    });
  } catch (error) {
    console.error(error);
    button.classList.toggle('saved', wasSaved);
    button.textContent = wasSaved ? '♥' : '♡';
    button.setAttribute('aria-label', 'Could not update favourite. Try again.');
  } finally {
    button.disabled = false;
  }
  return false;
}

window.toggleWishlist = toggleWishlist;

document.addEventListener('DOMContentLoaded', () => {
  document.querySelector('[data-close-address-modal]')?.addEventListener('click', () => {
    document.querySelector('[data-address-modal]')?.remove();
  });
  const checkoutForm = document.querySelector('[data-checkout-delivery]');
  if (checkoutForm) {
    const updateDelivery = () => {
      const method = checkoutForm.querySelector('input[name="delivery"]:checked')?.value || 'standard';
      const fee = method === 'express' ? 18 : Number(checkoutForm.dataset.standardFee);
      const total = Number(checkoutForm.dataset.subtotal) + Number(checkoutForm.dataset.tax) + fee;
      const format = (amount) => `RM ${amount.toFixed(2)}`;
      const feeLabel = document.querySelector('[data-checkout-delivery-fee]');
      const totalLabel = document.querySelector('[data-checkout-total]');
      const submit = checkoutForm.querySelector('[data-checkout-submit]');
      if (feeLabel) feeLabel.textContent = fee === 0 ? 'Free' : format(fee);
      if (totalLabel) totalLabel.textContent = format(total);
      if (submit) submit.textContent = `Place order · ${format(total)}`;
    };
    checkoutForm.querySelectorAll('input[name="delivery"]').forEach((input) => input.addEventListener('change', updateDelivery));
    updateDelivery();
    const cardPicker = checkoutForm.querySelector('[data-saved-card-picker]');
    const updatePayment = () => {
      if (cardPicker) cardPicker.hidden = checkoutForm.querySelector('input[name="payment"]:checked')?.value !== 'card';
    };
    checkoutForm.querySelectorAll('input[name="payment"]').forEach((input) => input.addEventListener('change', updatePayment));
    updatePayment();
  }
  document.querySelectorAll('[data-go-back]').forEach((button) => {
    button.addEventListener('click', () => {
      if (button.dataset.backUrl) {
        window.location.href = button.dataset.backUrl;
      } else if (window.history.length > 1) {
        window.history.back();
      } else {
        window.location.href = 'index.php';
      }
    });
  });

  const registerForm = document.querySelector('[data-register-form]');
  if (registerForm) {
    const birthday = registerForm.querySelector('#birthday');
    birthday?.addEventListener('keydown', (event) => {
      if (/^[0-9]$/.test(event.key)) event.preventDefault();
    });
    birthday?.addEventListener('click', () => {
      try { birthday.showPicker?.(); } catch (_) { /* The browser may open its picker on its own. */ }
    });
    const password = registerForm.querySelector('#register-password');
    const confirmation = registerForm.querySelector('#confirm-password');
    const hint = registerForm.querySelector('[data-password-match-hint]');

    const validatePasswordMatch = () => {
      if (!password || !confirmation) return;
      const matches = confirmation.value === password.value;
      confirmation.setCustomValidity(matches ? '' : 'Passwords do not match.');
      if (hint) {
        hint.textContent = !confirmation.value
          ? 'Enter the same password again.'
          : (matches ? 'Passwords match.' : 'Passwords do not match.');
        hint.classList.toggle('is-error', Boolean(confirmation.value) && !matches);
        hint.classList.toggle('is-valid', Boolean(confirmation.value) && matches);
      }
    };

    password?.addEventListener('input', validatePasswordMatch);
    confirmation?.addEventListener('input', validatePasswordMatch);
  }

  const bagToast = document.querySelector('[data-bag-toast]');
  const bagToastMessage = document.querySelector('[data-bag-toast-message]');
  let bagToastTimer;

  const hideBagToast = () => {
    if (!bagToast) return;
    bagToast.classList.remove('is-visible');
    window.setTimeout(() => { bagToast.hidden = true; }, 220);
  };

  const showBagToast = (cartCount) => {
    if (!bagToast || !bagToastMessage) return;
    window.clearTimeout(bagToastTimer);
    bagToastMessage.textContent = `Added to bag · ${cartCount} item${cartCount === 1 ? '' : 's'} in your bag`;
    bagToast.hidden = false;
    window.requestAnimationFrame(() => bagToast.classList.add('is-visible'));
    bagToastTimer = window.setTimeout(hideBagToast, 4200);
  };

  document.querySelector('[data-close-bag-toast]')?.addEventListener('click', hideBagToast);

  document.querySelector('[data-close-rating-modal]')?.addEventListener('click', () => {
    document.querySelector('[data-rating-modal]')?.remove();
  });

  document.querySelectorAll('form[data-add-to-bag]').forEach((form) => {
    let stockByVariant = {};
    try { stockByVariant = JSON.parse(form.dataset.variantStock || '{}'); } catch (_) { stockByVariant = {}; }
    const updateStock = () => {
      const colour = form.querySelector('[name="colour"]')?.value;
      const size = form.querySelector('[name="size"]')?.value;
      const amount = Number(stockByVariant[colour]?.[size] ?? 0);
      const message = document.querySelector('[data-stock-message]');
      const submit = document.querySelector(`[form="${form.id}"]`);
      if (message) message.textContent = amount > 0 ? `${amount} available` : 'Out of stock';
      if (submit) submit.disabled = amount <= 0;
    };
    updateStock();
    document.querySelectorAll('[data-choice]').forEach((choice) => choice.addEventListener('click', () => setTimeout(updateStock, 0)));
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const submitButton = document.querySelector(`[form="${form.id}"]`) || form.querySelector('button[type="submit"]');
      if (submitButton?.disabled) return;

      const originalLabel = submitButton?.textContent;
      if (submitButton) {
        submitButton.disabled = true;
        submitButton.textContent = 'Adding…';
      }

      try {
        const requestData = new FormData(form);
        requestData.set('async', '1');
        const endpoint = new URL(form.getAttribute('action') || 'actions.php', window.location.href);
        const response = await fetch(endpoint, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
          body: requestData,
        });
        if (!response.ok) throw new Error('Could not add item to bag');

        const result = await response.json();
        if (!result.added) throw new Error(result.message || 'This selection is unavailable');

        document.querySelectorAll('.bag-link b').forEach((count) => {
          count.textContent = result.cart_count;
        });
        showBagToast(Number(result.cart_count));

        if (submitButton) {
          submitButton.textContent = 'Added ✓';
          window.setTimeout(() => { submitButton.textContent = originalLabel; }, 1400);
        }
      } catch (error) {
        console.error(error);
        if (submitButton) {
          submitButton.textContent = error.message || 'Try again';
          window.setTimeout(() => { submitButton.textContent = originalLabel; }, 3000);
        }
      } finally {
        if (submitButton) {
          window.setTimeout(() => { submitButton.disabled = false; }, 500);
        }
      }
    });
  });

  document.querySelectorAll('[data-selectable]').forEach((card) => {
    card.addEventListener('click', () => {
      const input = card.querySelector('input');
      if (!input) return;
      input.checked = !input.checked;
      card.classList.toggle('is-selected', input.checked);
    });
  });

  const onboardingForm = document.querySelector('[data-onboarding-form]');
  if (onboardingForm) {
    const error = onboardingForm.querySelector('[data-onboarding-error]');
    onboardingForm.addEventListener('submit', (event) => {
      if (onboardingForm.querySelectorAll('input[name="styles[]"]:checked').length < 3) {
        event.preventDefault();
        error.hidden = false;
        error.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
    onboardingForm.querySelectorAll('[data-selectable]').forEach((card) => card.addEventListener('click', () => {
      if (onboardingForm.querySelectorAll('input[name="styles[]"]:checked').length >= 3) error.hidden = true;
    }));
  }

  document.querySelectorAll('[data-budget-range]').forEach((range) => {
    const output = document.querySelector('[data-budget-output]');
    range.addEventListener('input', () => { if (output) output.textContent = `RM ${range.value}`; });
  });

  document.querySelectorAll('[data-tabs] [data-tab-target]').forEach((button) => {
    button.addEventListener('click', () => {
      const group = button.closest('[data-tabs]');
      group.querySelectorAll('[data-tab-target]').forEach((item) => item.classList.remove('active'));
      button.classList.add('active');
      const value = button.dataset.tabTarget;
      document.querySelectorAll('[data-tab-item]').forEach((item) => {
        item.hidden = value !== 'all' && !item.dataset.tabItem.includes(value);
      });
    });
  });

  document.querySelectorAll('[data-product-search]:not([data-search-filter])').forEach((input) => {
    input.addEventListener('input', () => {
      const term = input.value.toLowerCase();
      document.querySelectorAll('[data-product-name]').forEach((card) => {
        card.hidden = !card.dataset.productName.toLowerCase().includes(term);
      });
    });
  });

  document.querySelectorAll('[data-choice]').forEach((button) => {
    button.addEventListener('click', () => {
      const selector = button.dataset.choice;
      document.querySelectorAll(`[data-choice="${selector}"]`).forEach((item) => item.classList.remove('active'));
      button.classList.add('active');
      const hidden = button.closest('form')?.querySelector(`input[name="${selector}"]`) || button.parentElement.querySelector('input[type="hidden"]');
      if (hidden) hidden.value = button.dataset.value || button.textContent.trim();
      if (selector === 'colour') {
        const label = document.querySelector('#colour-label');
        if (label) label.textContent = button.dataset.value || '';
        const colourInput = document.querySelector('#add-to-cart input[name="colour"]');
        if (colourInput) colourInput.value = button.dataset.value || '';
        document.querySelectorAll('[data-choice="colour"]').forEach((swatch) => swatch.setAttribute('aria-pressed', String(swatch === button)));
        const art = document.querySelector('[data-product-art] .product-art');
        if (art) {
          let photo = art.querySelector('.product-photo');
          if (button.dataset.image) {
            if (!photo) { photo = document.createElement('img'); photo.className = 'product-photo'; art.appendChild(photo); }
            photo.hidden = false;
            photo.style.display = '';
            photo.src = button.dataset.image;
            photo.alt = `${document.querySelector('.product-detail-copy h1')?.textContent.trim() || 'Product'} · ${button.dataset.value}`;
            art.classList.add('has-product-image');
          } else {
            if (photo) { photo.hidden = true; photo.style.display = 'none'; }
            if (!art.querySelector('.garment')) { const garment = document.createElement('span'); garment.className = 'garment'; art.appendChild(garment); }
            art.classList.remove('has-product-image');
          }
        }
      }
    });
  });

  document.querySelectorAll('[data-price-chart]').forEach((chart) => {
    let history = [];
    try { history = JSON.parse(chart.dataset.priceChart || '[]'); } catch (error) { return; }
    const svg = chart.querySelector('svg');
    const tooltip = chart.querySelector('.price-tooltip');
    if (!svg || !tooltip || history.length === 0) return;

    const showPoint = (event) => {
      const bounds = svg.getBoundingClientRect();
      const progress = Math.max(0, Math.min(1, (event.clientX - bounds.left) / bounds.width));
      const index = Math.round(progress * (history.length - 1));
      const point = history[index];
      const heading = document.createElement('strong');
      const detail = document.createElement('small');
      heading.textContent = `${point.label} · RM ${Number(point.price).toFixed(2)}`;
      detail.textContent = point.reason;
      tooltip.replaceChildren(heading, detail);
      tooltip.style.left = `${Math.max(8, Math.min(chart.clientWidth - 178, event.clientX - chart.getBoundingClientRect().left + 12))}px`;
      tooltip.style.top = '10px';
      tooltip.classList.add('is-visible');
      svg.querySelectorAll('.price-point').forEach((circle, pointIndex) => circle.classList.toggle('is-active', pointIndex === index));
    };
    svg.addEventListener('pointermove', showPoint);
    svg.addEventListener('pointerenter', showPoint);
    svg.addEventListener('pointerleave', () => {
      tooltip.classList.remove('is-visible');
      svg.querySelectorAll('.price-point').forEach((circle) => circle.classList.remove('is-active'));
    });
  });

  const renderPagination = (container, page, totalPages, onChange) => {
    if (!container) return;
    container.replaceChildren();
    container.hidden = totalPages <= 1;
    if (container.hidden) return;
    const createButton = (label, target, disabled, current = false) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = label;
      button.disabled = disabled;
      if (current) button.setAttribute('aria-current', 'page');
      button.addEventListener('click', () => onChange(target));
      container.appendChild(button);
    };
    createButton('← Previous', page - 1, page === 1);
    const label = document.createElement('span');
    label.textContent = `Page ${page} of ${totalPages}`;
    container.appendChild(label);
    createButton('Next →', page + 1, page === totalPages);
  };

  const orderTabs = document.querySelector('[data-order-tabs]');
  if (orderTabs) {
    const orderCards = [...document.querySelectorAll('.account-orders-list [data-tab-item]')];
    const pagination = document.querySelector('[data-orders-pagination]');
    const empty = document.querySelector('[data-orders-filter-empty]');
    let status = 'all';
    let page = 1;
    const showOrders = () => {
      const matching = orderCards.filter((card) => status === 'all' || card.dataset.tabItem === status);
      const pages = Math.max(1, Math.ceil(matching.length / 4));
      page = Math.min(page, pages);
      const visible = new Set(matching.slice((page - 1) * 4, page * 4));
      orderCards.forEach((card) => { card.hidden = !visible.has(card); });
      if (empty) empty.hidden = matching.length > 0;
      renderPagination(pagination, page, pages, (next) => { page = next; showOrders(); });
    };
    orderTabs.querySelectorAll('[data-tab-target]').forEach((button) => {
      button.addEventListener('click', () => {
        status = button.dataset.tabTarget;
        page = 1;
        orderTabs.querySelectorAll('[data-tab-target]').forEach((item) => item.classList.toggle('active', item === button));
        showOrders();
      });
    });
    showOrders();
  }

  const filters = document.querySelector('[data-product-filters]');
  const resultsPanel = document.querySelector('[data-search-results]');
  if (filters && resultsPanel) {
    const cards = [...resultsPanel.querySelectorAll('.search-result-card')];
    const searchInput = document.querySelector('[data-search-filter]');
    const priceRange = filters.querySelector('[data-filter-price]');
    const priceLabel = filters.querySelector('[data-price-value]');
    const countLabel = document.querySelector('[data-result-count]');
    const emptyState = document.querySelector('[data-filter-empty]');
    const pagination = document.querySelector('[data-product-pagination]');
    let page = 1;
    let currentSort = document.querySelector('[data-sort-controls] .active')?.dataset.sort || 'recommended';

    const selectedValues = (name) => [...filters.querySelectorAll(`input[name="${name}"]:checked`)].map((input) => input.value);
    const matchesDimension = (values, value) => values.length === 0 || values.includes(value);

    const applyFilters = (resetPage = true) => {
      if (resetPage) page = 1;
      const categories = selectedValues('category');
      const audiences = selectedValues('audience');
      const styles = selectedValues('style');
      const sizes = selectedValues('size');
      const maximumPrice = Number(priceRange.value);
      const searchTerm = searchInput.value.trim().toLowerCase();
      priceLabel.textContent = `RM ${maximumPrice}`;

      const visibleCards = cards.filter((card) => {
        const fits = matchesDimension(categories, card.dataset.category)
          && matchesDimension(audiences, card.dataset.audience)
          && matchesDimension(styles, card.dataset.style)
          && Number(card.dataset.price) <= maximumPrice
          && (sizes.length === 0 || sizes.some((size) => card.dataset.sizes.split('|').includes(size)))
          && (!searchTerm || card.dataset.productName.toLowerCase().includes(searchTerm));
        card.hidden = !fits;
        return fits;
      });

      const sortOrder = [...visibleCards].sort((left, right) => {
        if (currentSort === 'price') return Number(left.dataset.price) - Number(right.dataset.price);
        if (currentSort === 'newest') return Number(right.dataset.productId) - Number(left.dataset.productId);
        return Number(right.querySelector('.match-badge')?.textContent.match(/\d+/)?.[0] || 0) - Number(left.querySelector('.match-badge')?.textContent.match(/\d+/)?.[0] || 0);
      });
      sortOrder.forEach((card) => resultsPanel.appendChild(card));
      const columnCount = getComputedStyle(resultsPanel).gridTemplateColumns.split(' ').filter(Boolean).length || 1;
      const perPage = columnCount * 4;
      const pages = Math.max(1, Math.ceil(sortOrder.length / perPage));
      page = Math.min(page, pages);
      const pageCards = new Set(sortOrder.slice((page - 1) * perPage, page * perPage));
      cards.forEach((card) => { card.hidden = !pageCards.has(card); });
      renderPagination(pagination, page, pages, (next) => { page = next; applyFilters(false); });
      countLabel.textContent = visibleCards.length;
      emptyState.hidden = visibleCards.length !== 0;
    };

    filters.querySelectorAll('input').forEach((input) => input.addEventListener(input.type === 'range' ? 'input' : 'change', () => applyFilters()));
    searchInput.addEventListener('input', () => applyFilters());
    window.addEventListener('resize', () => applyFilters(false));
    document.querySelectorAll('[data-sort]').forEach((button) => button.addEventListener('click', () => {
      currentSort = button.dataset.sort;
      document.querySelectorAll('[data-sort]').forEach((item) => item.classList.toggle('active', item === button));
      applyFilters();
    }));
    filters.querySelector('[data-clear-filters]').addEventListener('click', () => {
      filters.querySelectorAll('input[type="checkbox"]').forEach((input) => { input.checked = input.name !== 'size'; });
      priceRange.value = priceRange.max;
      searchInput.value = '';
      applyFilters();
    });
    applyFilters();
  }

});
