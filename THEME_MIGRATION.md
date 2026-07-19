# URANS Theme Update

## 1. Load the stylesheet after Bootstrap and SB Admin 2

```php
<link href="<?= url_for('/assets/css/sb-admin-2.min.css'); ?>" rel="stylesheet">
<link href="<?= url_for('/assets/css/theme.css'); ?>" rel="stylesheet">
```

`theme.css` must be loaded last so its variables and component overrides take effect.

## 2. Put the role theme class on one parent element

Recommended:

```php
<body id="page-top" class="<?= h(role_theme()); ?>">
```

Alternative:

```php
<div id="wrapper" class="<?= h(role_theme()); ?>">
```

Use only one parent. The class must wrap the entire interface.

## 3. Change the sidebar class

Old:

```php
<ul class="navbar-nav bg-gradient-<?= role_theme(); ?> sidebar sidebar-dark accordion">
```

New:

```php
<ul class="navbar-nav sidebar sidebar-dark accordion">
```

The parent role class now controls the sidebar color through CSS variables.

For backward compatibility, `theme.css` also overrides `.bg-gradient-primary`, but removing the generated Bootstrap color class is cleaner.

## 4. Replace the old helper

Replace the existing `role_theme()` with the version in `role_theme_helper.php`.

Old return values:

- dark
- primary
- success
- info
- warning
- secondary
- danger

New return values:

- theme-superuser
- theme-admin
- theme-inspector
- theme-liaison
- theme-neighboring
- theme-international
- theme-executive

## 5. Existing Bootstrap component classes continue to work

No page-by-page replacement is required for standard classes such as:

```text
btn-primary
text-primary
bg-primary
border-left-primary
badge-primary
alert-primary
btn-success
btn-warning
btn-danger
btn-info
```

The new stylesheet maps them to the centralized theme variables.

## 6. Search the project for dynamic role color usage

Search:

```text
role_theme()
bg-gradient-<?=
bg-<?=
text-<?=
border-left-<?=
```

Any code that expects `role_theme()` to return Bootstrap names must be changed to use the role class on the parent element instead.

## 7. File destinations

```text
public/assets/css/theme.css
private/helpers/role_theme_helper.php
```

Use the actual helper filename already loaded by `initialize.php`; replacing the function in the existing helper is preferable to loading a duplicate.
