# Project Rules & Best Practices

## Internationalization (i18n) & Translation Keys
- **No Hardcoded Fallback Strings in `this.t('key')` calls**:
  Do NOT pass or chain hardcoded fallback strings when calling translation methods (e.g. avoid `this.t('sysmon.clear_cache_confirm') || "Êtes-vous sûr..."`).
  Call `this.t('key', replacements)` directly and let the i18n engine return the missing key string if unmapped. This ensures missing translations or untranslated keys are immediately visible during development and testing.
- **App-Scoped Locales Isolation (`apps/<app>/locales/`)**:
  Translations specific to an application MUST live inside that application's own `apps/<app>/locales/{fr,en,ja}.json` files (auto-discovered and merged by `PluginDiscovery::getAppTranslations()`), NOT in the root system `locales/{fr,en,ja}.json` files which are reserved for core WebOS/shell strings.

## Refactoring & Préservation Fonctionnelle Stricte
- **100% Iso-Fonctionnel Obligatoire** :
  Tout refactoring architectural, découpage de fichier ou réorganisation de code doit être **100% iso-fonctionnel**.
  Aucune fonctionnalité, raccourci, modalité de sélection, interaction ou feature existante ne doit être supprimée silencieusement ou par oubli.
  Tout test unitaire et fonctionnel existant doit continuer de passer sans régression.

## Thèmes de Couleurs & Lisibilité (Règle Absolue)
- **Utiliser uniquement les tokens CSS réels définis dans `config/themes.php`** :
  `--window-bg`, `--bg-main`, `--bg-card`, `--header-bg`, `--menu-bar-bg`, `--sidebar-bg`, `--text-main`, `--text-muted`, `--border-color`, `--border-color-hover`, `--accent-primary`.
- **Interdiction absolue de variables inexistantes (ex. `--bg-panel`) ou de couleurs de fond/texte codées en dur incompatibles entre thèmes clairs (`light-minimal`) et sombres (`polaroid-classic`, `dark-glass`, `cyberpunk`)** :
  Tout modal, widget, tiroir, panneau ou carte doit garantir un contraste élevé et une lisibilité parfaite sur l'ensemble des thèmes clairs et sombres.

