# Language Engine

**Version:** v0.6.0

**Status:** Stable

**Since:** v0.6.0

---

# Purpose

The Language Engine provides multilingual support across the URANS application.

It separates user interface language resources from application logic, ensuring all UI text can be translated without modifying business logic.

---

# Scope

Included

- User interface localization
- Language Helper
- Language resource files
- Shared translations
- Module translations

Not Included

- Database content translation
- User-generated content
- Audit log data
- Notification transaction data

---

# Dependencies

This module depends on:

- Session
- View Layer

---

# Architecture Overview

```
View

↓

Language Helper

↓

Language Resource

↓

Translated Text

↓

User Interface
```

---

# Application Flow

```
View

↓

t('group', 'key')

↓

current_lang()

↓

private/lang/{language}/{group}.php

↓

Translated Text

↓

UI
```

---

# Folder Structure

```
private/

└── lang/

    ├── th/
    │   ├── admin.php
    │   ├── auth.php
    │   ├── common.php
    │   ├── footer.php
    │   ├── risk.php
    │   ├── sidebar.php
    │   └── topbar.php
    │
    └── en/
        ├── admin.php
        ├── auth.php
        ├── common.php
        ├── footer.php
        ├── risk.php
        ├── sidebar.php
        └── topbar.php
```

---

# Translation Groups

Language resources are divided into two categories.

## Shared Layout

Used throughout the entire application.

- common.php
- sidebar.php
- topbar.php
- footer.php

## Module Translation

Each application module owns one language file.

Examples

- auth.php
- admin.php
- profile.php
- notification.php
- dashboard.php
- risk.php

A module language file contains all user interface text within that module except shared layout components.

---

# Components

## Language Helper

Responsibilities

- Detect current language
- Load language resources
- Cache language groups
- Return translated text

---

## Language Files

Responsibilities

- Store translations
- Separate shared and module resources
- Keep UI text independent from business logic

---

## View

Responsibilities

- Display translated text
- Never hardcode user-visible strings

---

# Public Interfaces

```php
current_lang();

t($group, $key);
```

---

# Business Rules

- All user interface text must use the Language Helper.
- Views must never hardcode user-visible text.
- Translation keys should use lowercase snake_case.
- Shared text belongs in shared language files.
- Module-specific text belongs in its module language file.
- Database records are not translated.
- Role and Status values should be translated using language files.

---

# Design Principles

## Separation of Concerns

Language resources are separated from application logic.

---

## Module-based Organization

Language resources are organized by application modules instead of individual pages.

Recommended

```
admin.php
profile.php
notification.php
dashboard.php
risk.php
```

Not Recommended

```
users_index.php
users_add.php
country_edit.php
```

---

## Configuration over Code

Translations are stored in language files rather than PHP Views.

---

# Coding Standards

Always use

```php
<?= t('group', 'key'); ?>
```

Examples

```php
<?= t('common', 'save'); ?>

<?= t('sidebar', 'menu_users'); ?>

<?= t('admin', 'user_management'); ?>
```

Never hardcode

```php
Save

Delete

User Management

Dashboard
```

inside Views.

---

# Error Handling

If a translation key is missing,

```php
t()
```

returns the translation key.

---


## JavaScript Localization

JavaScript cannot call the Language Helper directly.

Expose translated strings from PHP before loading JavaScript.

Example

```php
<script>
const LANG = {
    topbar: {
        no_notifications: "<?= t('topbar', 'no_notifications'); ?>"
    }
};
</script>

# Performance Considerations

- Language files are loaded only once per request.
- Loaded language groups are cached in memory.
- Only requested language groups are loaded.

---

# Future Extensions

Current architecture supports

- Additional languages
- Language fallback
- Parameter replacement
- Pluralization
- RTL language support

---

# Version History

| Version | Description |
|---------|-------------|
| v0.6.0 | Initial Language Engine |

---

# Related Documents

- ARCHITECTURE_TEMPLATE.md
- NOTIFICATION_ENGINE.md

---

# Summary

The Language Engine provides centralized multilingual support for URANS by separating user interface text from application logic. Shared layout translations and module-based language files keep the system maintainable, scalable, and consistent while enabling new modules and languages to be added with minimal changes.