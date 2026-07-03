function loadTopbarNotifications() {
  if (typeof NOTIFICATION_FETCH_URL === 'undefined') {
    return;
  }

  const countEl = document.getElementById('alert-count');
  const listEl = document.getElementById('alert-list');

  if (!countEl || !listEl) {
    return;
  }

  fetch(NOTIFICATION_FETCH_URL)
    .then(response => response.json())
    .then(data => {
      if (!data.success) {
        return;
      }

      const count = parseInt(data.count, 10) || 0;

      if (count > 0) {
        countEl.textContent = count;
        countEl.style.display = 'inline-block';
      } else {
        countEl.textContent = '';
        countEl.style.display = 'none';
      }

      if (!data.items || data.items.length === 0) {
        listEl.innerHTML = `
          <div class="dropdown-item text-gray-500 small">
            ${LANG.topbar.no_notifications}
          </div>
        `;
        return;
      }

      listEl.innerHTML = '';

      data.items.forEach(item => {
        const id = item.id;        // <-- ต้องมีบรรทัดนี้
        const title = item.title || LANG.topbar.notification;
        const message = item.message || '';
        const createdAt = item.created_at || '';
        const isUnread = parseInt(item.is_read, 10) === 0;

        listEl.innerHTML += `
          <a class="dropdown-item d-flex align-items-center topbar-notification-item"
            href="#"
            data-id="${id}">
            <div>
              <div class="small text-gray-500">${createdAt}</div>
              <span class="${isUnread ? 'font-weight-bold' : ''}">
                ${title}
              </span>
              <div class="small text-gray-700">
                ${message}
              </div>
            </div>
          </a>
        `;
      });

      bindNotificationClick();
    })
    .catch(error => {
      console.error('Notification fetch failed:', error);
    });
}

function bindNotificationClick() {
  if (typeof NOTIFICATION_MARK_READ_URL === 'undefined') {
    return;
  }

  const items = document.querySelectorAll('.topbar-notification-item');

  items.forEach(item => {
    item.addEventListener('click', function (event) {
      event.preventDefault();

      const id = this.dataset.id;

      if (!id) {
        return;
      }

      const formData = new FormData();
      formData.append('id', id);

      fetch(NOTIFICATION_MARK_READ_URL, {
        method: 'POST',
        body: formData
      })
        .then(response => response.json())
        .then(data => {
          if (data.success) {
            loadTopbarNotifications();
          }
        })
        .catch(error => {
          console.error('Mark read failed:', error);
        });
    });
  });
}

document.addEventListener('DOMContentLoaded', function () {
  loadTopbarNotifications();
  setInterval(loadTopbarNotifications, 60000);
});