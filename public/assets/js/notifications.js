let isMarkAllRequestInFlight = false;

function hasSwal() {
  return typeof Swal !== 'undefined' && typeof Swal.fire === 'function';
}

function showConfirmDialog(title, text, confirmText, cancelText) {
  if (hasSwal()) {
    return Swal.fire({
      title: title,
      text: text,
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: confirmText,
      cancelButtonText: cancelText
    }).then(result => !!result.isConfirmed);
  }

  return Promise.resolve(window.confirm(`${title}\n${text}`));
}

function showErrorDialog(title, text) {
  if (hasSwal()) {
    return Swal.fire({
      title: title,
      text: text,
      icon: 'error'
    });
  }

  window.alert(`${title}\n${text}`);
  return Promise.resolve();
}

function showSuccessDialog(title, text) {
  if (hasSwal()) {
    return Swal.fire({
      title: title,
      text: text,
      icon: 'success',
      timer: 1200,
      showConfirmButton: false
    });
  }

  window.alert(`${title}\n${text}`);
  return Promise.resolve();
}

function syncMarkAllButtons(count) {
  const markAllButtons = document.querySelectorAll('.js-mark-all-read[data-action="mark-all-read"]');
  markAllButtons.forEach(button => {
    if (count > 0) {
      button.disabled = false;
      button.style.display = '';
    } else {
      button.disabled = true;
      button.style.display = 'none';
    }
  });
}

function setTopbarEmptyState() {
  const listEl = document.getElementById('alert-list');
  if (!listEl) {
    return;
  }

  const emptyText = (LANG.topbar && LANG.topbar.no_new_notifications) || 'ไม่มีข้อความใหม่';
  listEl.innerHTML = `
    <div class="dropdown-item text-gray-500 small">
      ${emptyText}
    </div>
  `;
}

function updateTopbarCount(count) {
  const countEl = document.getElementById('alert-count');
  if (!countEl) {
    return;
  }

  if (count > 0) {
    countEl.textContent = count;
    countEl.style.display = 'inline-block';
  } else {
    countEl.textContent = '';
    countEl.style.display = 'none';
  }
}

function updateHistoryUnreadCard(count) {
  const unreadCardEl = document.querySelector('[data-role="history-unread-count"]');
  if (unreadCardEl) {
    unreadCardEl.textContent = String(count);
  }
}

function markHistoryRowsAsRead() {
  const rows = document.querySelectorAll('.notification-item[data-read="0"]');

  rows.forEach(row => {
    row.dataset.read = '1';
    row.classList.remove('bg-light');

    const titleEl = row.querySelector('.font-weight-bold');
    if (titleEl) {
      titleEl.classList.remove('font-weight-bold');
    }

    const statusEl = row.querySelector('.notification-read-status');
    if (statusEl) {
      statusEl.classList.remove('badge-warning');
      statusEl.classList.add('badge-secondary');
      statusEl.textContent = row.dataset.labelRead || 'Read';
    }
  });
}

function parseJsonResponse(response) {
  const contentType = response.headers.get('content-type') || '';
  if (contentType.indexOf('application/json') === -1) {
    return Promise.reject(new Error('Invalid content type'));
  }

  return response.text().then(rawText => {
    try {
      return {
        rawText: rawText,
        data: JSON.parse(rawText)
      };
    } catch (error) {
      throw new Error('JSON parse error');
    }
  });
}

function postNotificationAction(url, formData) {
  return fetch(url, {
    method: 'POST',
    body: formData,
    cache: 'no-store'
  }).then(response => {
    if (!response.ok) {
      throw new Error(`Request failed with status ${response.status}`);
    }

    return parseJsonResponse(response).then(result => result.data);
  });
}

function loadTopbarNotifications() {
  if (typeof NOTIFICATION_FETCH_URL === 'undefined') {
    return;
  }

  const listEl = document.getElementById('alert-list');
  const countEl = document.getElementById('alert-count');

  if (!listEl || !countEl) {
    return;
  }

  fetch(NOTIFICATION_FETCH_URL, { cache: 'no-store' })
    .then(response => {
      if (!response.ok) {
        throw new Error(`Request failed with status ${response.status}`);
      }
      return parseJsonResponse(response);
    })
    .then(result => {
      const data = result.data;
      if (!data.success) {
        return;
      }

      const count = parseInt(data.count, 10) || 0;
      updateTopbarCount(count);
      syncMarkAllButtons(count);

      if (!data.items || data.items.length === 0) {
        setTopbarEmptyState();
        return;
      }

      listEl.innerHTML = '';
      data.items.forEach(item => {
        const id = item.id;
        const title = item.title || (LANG.topbar && LANG.topbar.notification) || 'Notification';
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
    })
    .catch(error => {
      console.error('Notification fetch failed:', error);
    });
}

function markAllNotificationsRead(triggerElement) {
  if (typeof NOTIFICATION_MARK_ALL_READ_URL === 'undefined' || typeof NOTIFICATION_CSRF_TOKEN === 'undefined') {
    return Promise.resolve();
  }

  if (isMarkAllRequestInFlight) {
    return Promise.resolve();
  }

  const confirmTitle = (LANG.topbar && LANG.topbar.mark_all_confirm_title) || 'Mark all as read?';
  const confirmText = (LANG.topbar && LANG.topbar.mark_all_confirm_text) || 'All notifications will be marked as read.';
  const confirmButtonText = (LANG.topbar && LANG.topbar.confirm) || 'Confirm';
  const cancelButtonText = (LANG.topbar && LANG.topbar.cancel) || 'Cancel';
  const successTitle = (LANG.topbar && LANG.topbar.success_title) || 'Success';
  const successMessage = (LANG.topbar && LANG.topbar.mark_all_success_message) || 'All notifications were marked as read.';
  const errorTitle = (LANG.topbar && LANG.topbar.error_title) || 'Error';
  const errorMessage = (LANG.topbar && LANG.topbar.error_message) || 'Unable to complete the request. Please try again.';

  return showConfirmDialog(confirmTitle, confirmText, confirmButtonText, cancelButtonText)
    .then(isConfirmed => {
      if (!isConfirmed) {
        return;
      }

      isMarkAllRequestInFlight = true;
      if (triggerElement) {
        triggerElement.disabled = true;
      }

      const formData = new FormData();
      formData.append('csrf_token', NOTIFICATION_CSRF_TOKEN);

      return postNotificationAction(NOTIFICATION_MARK_ALL_READ_URL, formData)
        .then(data => {
          if (!data.success) {
            throw new Error('Mark-all returned success=false');
          }

          updateTopbarCount(0);
          setTopbarEmptyState();
          updateHistoryUnreadCard(0);
          markHistoryRowsAsRead();
          syncMarkAllButtons(0);
          return showSuccessDialog(successTitle, successMessage);
        })
        .catch(error => {
          console.error('Mark all read failed:', error);
          return showErrorDialog(errorTitle, errorMessage);
        })
        .finally(() => {
          isMarkAllRequestInFlight = false;
          if (triggerElement) {
            triggerElement.disabled = false;
          }
        });
    });
}

function markNotificationRead(notificationId, historyRowElement) {
  if (!notificationId || typeof NOTIFICATION_MARK_READ_URL === 'undefined' || typeof NOTIFICATION_CSRF_TOKEN === 'undefined') {
    return;
  }

  const formData = new FormData();
  formData.append('system_notification_id', notificationId);
  formData.append('csrf_token', NOTIFICATION_CSRF_TOKEN);

  postNotificationAction(NOTIFICATION_MARK_READ_URL, formData)
    .then(data => {
      if (!data.success) {
        return;
      }

      if (historyRowElement) {
        historyRowElement.dataset.read = '1';
        historyRowElement.classList.remove('bg-light');

        const titleEl = historyRowElement.querySelector('.font-weight-bold');
        if (titleEl) {
          titleEl.classList.remove('font-weight-bold');
        }

        const statusEl = historyRowElement.querySelector('.notification-read-status');
        if (statusEl) {
          statusEl.classList.remove('badge-warning');
          statusEl.classList.add('badge-secondary');
          statusEl.textContent = historyRowElement.dataset.labelRead || 'Read';
        }

        const unreadCardEl = document.querySelector('[data-role="history-unread-count"]');
        if (unreadCardEl) {
          const currentCount = parseInt(unreadCardEl.textContent || '0', 10) || 0;
          updateHistoryUnreadCard(Math.max(0, currentCount - 1));
        }
      }

      loadTopbarNotifications();
    })
    .catch(error => {
      console.error('Mark read failed:', error);
    });
}

function bindNotificationRuntimeDelegation() {
  document.addEventListener('click', function (event) {
    const markAllTrigger = event.target.closest('.js-mark-all-read[data-action="mark-all-read"]');
    if (markAllTrigger) {
      event.preventDefault();
      markAllNotificationsRead(markAllTrigger);
      return;
    }

    const topbarItem = event.target.closest('.topbar-notification-item[data-id]');
    if (topbarItem) {
      event.preventDefault();
      markNotificationRead(topbarItem.dataset.id, null);
      return;
    }

    const historyItem = event.target.closest('.notification-item[data-id]');
    if (historyItem) {
      event.preventDefault();
      if (historyItem.dataset.read === '1') {
        return;
      }
      markNotificationRead(historyItem.dataset.id, historyItem);
    }
  });
}

document.addEventListener('DOMContentLoaded', function () {
  bindNotificationRuntimeDelegation();
  loadTopbarNotifications();
  setInterval(loadTopbarNotifications, 60000);
});