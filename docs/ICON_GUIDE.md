# URANS Icon Guide

Version: 1.0

---

## Purpose

Define a consistent icon standard across the entire URANS application.

Goals

- Improve usability
- Consistent UI
- Easy maintenance
- Reduce icon selection decisions

---

# Navigation

| Module | Icon |
|---------|------|
| Dashboard | fa-tachometer-alt |
| Users | fa-users |
| Profile | fa-user |
| Notifications (System) | fa-bell |
| Notification (Port Entry) | fa-ship |
| Preliminary Weight | fa-weight-hanging |
| Notification Ports | fa-warehouse |
| Risk Assessment | fa-chart-line |
| PPS | fa-file-excel |
| Ports | fa-anchor |
| Countries | fa-globe-asia |
| Species | fa-fish |
| Reports | fa-file-alt |
| Audit Logs | fa-history |
| Settings | fa-cogs |

---

# Standard Actions

| Action | Icon | Color |
|---------|------|-------|
| View | fa-eye | secondary |
| Add | fa-plus | success |
| Edit | fa-edit | warning |
| Delete | fa-trash-alt | danger |
| Risk Assessment | fa-chart-line | primary |
| Download | fa-download | success |
| Upload | fa-upload | primary |
| Import | fa-file-import | primary |
| Export | fa-file-export | success |
| Print | fa-print | info |
| History | fa-history | dark |
| Search | fa-search | secondary |
| Refresh | fa-sync-alt | info |

---

# Status Icons

| Status | Icon | Color |
|---------|------|-------|
| Success | fa-check-circle | success |
| Warning | fa-exclamation-triangle | warning |
| Error | fa-times-circle | danger |
| Pending | fa-clock | secondary |
| Processing | fa-spinner | info |

---

# Risk Levels

| Risk | Icon | Color |
|------|------|-------|
| HIGH | fa-arrow-up | danger |
| MEDIUM | fa-minus | warning |
| LOW | fa-arrow-down | success |

---

# Table Actions

Table actions should use icon-only links.

Example

✔ Correct

<a class="text-primary" title="View">
    <i class="fas fa-eye fa-fw"></i>
</a>

✘ Avoid

<button class="btn btn-primary btn-sm">
    View
</button>

Reason

- Cleaner UI
- Smaller row height
- Better readability

---

# Sidebar

Sidebar icons should use

fas fa-fw

Example

<i class="fas fa-fw fa-ship"></i>

---

# Topbar

Topbar icons should use

fas

without additional sizing.

---

# Rules

✓ One meaning = One icon

Never use different icons for the same action.

Example

Delete

✔ fa-trash-alt

✘ fa-times

✘ fa-minus-circle

✘ fa-ban

---

# Reserved Icons

fa-bell

Reserved only for

System Notifications

Never use for

- Port Entry Notifications
- Alerts
- Risk

---

End of Document