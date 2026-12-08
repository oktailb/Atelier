# 🏗️ Architecture Système — Atelier by GallusTech

Ce document détaille l'architecture interne d'**Atelier by GallusTech**, la répartition des responsabilités entre le serveur (Kernel PHP) et le client (Userland JavaScript), ainsi que le cycle de vie des données et des requêtes.

---

## 1. Vue d'Ensemble & Découpage

Atelier by GallusTech adopte une architecture **Micro-Kernel + Userland** :
- **Serveur (Kernel PHP 7.4+ / 8.x)** : Zéro framework lourd, zéro base de données obligatoire. Il gère l'isolation du système de fichiers (VFS), l'authentification BCRYPT, la protection CSRF, la génération de miniatures (GD / FFmpeg) et le dispatching des appels API.
- **Navigateur (Userland Vanilla JS / CSS3)** : Environnement multi-tâches avec gestionnaire de fenêtres (`WindowManager`), barre supérieure dynamique façon macOS (`MenuBarManager`), bus d'événements IPC (`EventBus`), client d'appels système (`SyscallClient`), internationalisation réactive en temps réel (`I18nEngine`) et toolkit UI déclaratif.

![Architecture Modulaire Atelier by GallusTech](assets/architecture.svg)

---

## 2. Points d'Entrée HTTP & Routing

| Point d'Entrée | Rôle | Sécurité / Comportement |
|---|---|---|
| `index.php` | Shell HTML du bureau WebOS | Injecte le DOM racine, les variables de thème/Marque Blanche, le nonce CSP, le token CSRF et délègue `/s/<token>` en mode `gallery` vers `delivery.php`. |
| `system/endpoints/api.php` | Passerelle API REST / Syscall | Vérifie le jeton CSRF sur toutes les actions mutantes (`POST`), dispatche les actions noyau et les contrôleurs d'applications (`manifest.backend`) via `ActionRouter`. |
| `system/endpoints/thumb.php` | Moteur de distribution média et miniatures | Sert les flux bruts (`raw=1`), les téléchargements (`download=1`), les vignettes GD/FFmpeg et renvoie `403 X-Atelier-E2EE: locked` sur les comptes E2EE. |
| `system/endpoints/delivery.php` | Portail Galerie de Livraison Client & E2EE `#k=` | Sert le portail autonome Marque Blanche (`/s/<token>`), les aperçus filigranés GD, les ZIP HD sélectifs et les flux `asset=raw` pour le déchiffrement client `#k=`. |
| `system/endpoints/branding_asset.php` | Assets Marque Blanche | Sert logo et favicon (ETag, `nosniff`, CSP SVG sandboxée). |
| `system/endpoints/archive.php` | Générateur d'archives à la volée | Crée des ZIP/TAR en streaming à la demande pour un sous-dossier sélectionné. |
| `system/endpoints/dav.php` | Passerelle WebDAV (`/dav/`) | Montage natif OS RFC 4918 authentifié par *App Passwords* (`/dav/home` bloqué en E2EE). |
| `system/endpoints/export.php` | Export RGPD (`/e/<token>`) | Téléchargement streamé ZIP + empreinte `SHA-256` et purge confirmée. |
| `system/endpoints/calendar_public.php` | Calendrier public (`/book/`, `/cal/`) | Prise de rendez-vous publique et flux iCalendar `.ics` en lecture seule. |
| `system/endpoints/avatar.php` / `webapp.php` / `setup.php` | Avatars, Apps externes & Assistant `/setup` | Distribution sécurisée d'avatars, apps WASM isolables (`external_apps_origin`) et assistant premier démarrage auto-verrouillé. |
| `apps/<id>/backend/*.php` | Contrôleur backend optionnel d'application | Chargé côté serveur par `ActionRouter` via la déclaration `manifest.json` → `backend` (l'accès HTTP direct aux `.php` dans `apps/` est bloqué en 403 par `.htaccess` et `nginx.conf`). |

![Pipeline Média et Virtual File System](assets/vfs-media-pipeline.svg)

---

## 3. Découplage Fondamental : `config/` vs `storage/`

Le projet sépare strictement la configuration système des données applicatives modifiables au runtime :

| Dossier | Contenu | Qui l'administre | Exemples |
|---|---|---|---|
| **`config/`** | Configuration **statique & système** | Administrateur / déploiement | `config.php`, `security.php`, `mime_types.php`, `themes.php`, `desktop.json` |
| **`storage/`** | Données **dynamiques & runtime** | Système et applications | `storage/.thumbnails/`, `storage/session/`, `storage/disabled_apps.json`, `storage/autostart.json` |

> [!IMPORTANT]
> **Règle d'or pour les applications** :
> Une application ne doit **jamais** écrire dans `config/`. Toutes ses données persistantes doivent être stockées dans `storage/` ou via son propre sous-répertoire applicatif (`storage/apps/<id>/`).

---

## 4. Système de Découverte Dynamique (`PluginDiscovery`)

Atelier by GallusTech ne possède aucun registre d'applications codé en dur :
1. Au démarrage, `Atelier\Kernel\PluginDiscovery::getDiscoveredApps()` scanne le dossier `apps/` (ainsi que les sous-dossiers de niveau 1 comme `apps/games/*` ou `apps/ffs-apps/*`).
2. Pour chaque sous-dossier contenant un `manifest.json` ou un fichier `<nom>.js` / `app.js` :
   - Les scripts auxiliaires (`manifest.scripts`) et le script principal (`manifest.entry.js` ou `app.js`) sont indexés.
   - La feuille de style (`manifest.entry.css` ou `style.css`) est indexée.
   - Les traductions locales (`apps/<id>/locales/*.json`) sont agrégées.
3. **Filtrage des applications désactivées** :
   `PluginDiscovery::getDisabledAppIds()` résout la liste selon la priorité :
   1. `storage/disabled_apps.json` (modifié via le panneau Paramètres).
   2. Variable `$disabled_apps` dans `config/config.php`.
   3. Fichier optionnel `config/disabled_apps.json`.
   4. Propriété déclarative `"enabled_by_default": false` dans le `manifest.json` de l'application.

---

## 5. Virtual File System (VFS) & Isolation

Le système de fichiers virtuel ([system/kernel/FS/](../system/kernel/FS/)) isole l'utilisateur du système hôte :
- **Sandboxing strict** : Tout chemin d'accès relatif est résolu via `realpath()` et doit obligatoirement résider sous `$real_base_dir` (`storage/media` par défaut).
- **Protection contre le Directory Traversal** : Toute tentative d'évasion (`../`, chemins absolus Windows/Unix, encodages nuls `%00`) est rejetée avec une erreur 403 ou 404.
- **Gestion des Dotfiles Unix** : Les fichiers de configuration locaux (`.title`, `.desc`, `.comment`, `.bg`, `.theme`, `.private`, `.password`) sont interprétés par le VFS et protégés contre l'accès direct en lecture par le serveur web via `.htaccess`.
