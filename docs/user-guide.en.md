# 👤 User Guide — Atelier by GallusTech

> [🇫🇷 Français](user-guide.md) | 🇬🇧 **English** | [🏠 README](../README.en.md) | [📖 Documentation Hub](../DOCUMENTATION.md)

This guide covers day-to-day usage of **Atelier by GallusTech**: the WebOS desktop, File Explorer, Time Machine, Calendar, AI Companion, Client Delivery Galleries, Zero-Knowledge E2EE vaults & `#k=` links, WebDAV mounting, and GDPR privacy tools.

---

## 1. Getting Started, Sign-In & Profile

### Authentication Options
Depending on your instance configuration, you can sign in with:
- **Username + Password** (with **TOTP 2FA** code or single-use recovery codes if enabled).
- **Passkeys / FIDO2 Security Keys (WebAuthn)**: passwordless sign-in via Touch ID, Face ID, Windows Hello, or hardware keys (YubiKey).
- **OpenID Connect (OIDC) SSO**: single sign-on via Authentik, Keycloak, Google, Authelia, etc.
- **Self-registration or invite links (`?invite=<token>`)** when enabled by the administrator.

### Onboarding Tour & Profile
- On first launch, a **5-step interactive onboarding tour** introduces the Desktop, File Explorer, AI Companion, and Settings.
- Under **Control Panel → Security / My Profile**, update your display name, **avatar** (PNG/JPEG/WebP), password, **Passkeys**, **TOTP 2FA** (100% locally generated SVG QR code), and **WebDAV App Passwords**.

---

## 2. Mastering the WebOS Desktop

- **Window Management (`WindowManager`)**: Move, resize, maximize, or magnetically **snap** windows to edges and quarters. Switch across multiple **Virtual Desktops** and preview all open windows via **Exposé**.
- **Desktop Grid & Lasso Selection**: Snap shortcuts to the magnetic grid or select multiple items with a rubber-band lasso. Your desktop is **strictly isolated** from every other user.
- **Launchpad, Dock, Widgets & Notifications**: Launch apps from the **Launchpad** or modernized **Dock**, pin **Desktop Widgets**, and review alerts in the **Notification Center**.
- **Command Palette (`Ctrl+Shift+P`)**: Instantly search and trigger any app, system command, or indexed file (including local encrypted search in E2EE mode).
- **Focus / Pomodoro Mode**: Built-in timer with gentle Web Audio synthesized chimes.
- **Themes & Languages**: Hot-swap themes (`polaroid-classic`, `dark-glass`, `light-minimal`, `cyberpunk`), 9 window decorations, dynamic wallpapers, and UI language (**FR / EN / JA** via the top-bar flags) without reloading.

---

## 3. File Explorer & Time Machine

### View Profiles & Folder Inheritance
Each folder remembers your chosen profile and automatically passes it down to subfolders:
1. **Pro Mode *(Default)***: Unified folders-first sortable table (Name/Type/Size/Date, checkboxes, Tags/GPS/Share/Lock badges).
2. **Thumbnails Mode**: Large Grid or Mosaic previews with a status-bar zoom slider.
3. **Media Mode**: Polaroid cards, immersive video strips, and **Autorun** presentations.

### Navigation, Productivity & Transfers
- **Multi-Tabs (`Ctrl+T` / `Ctrl+W`)**, **Dual-Pane Commander (`F3`)**, history (`Alt+←/→/↑`), editable address bar (`Ctrl+L`), and inline rename (`F2`).
- **Quick Look (`Space`)**: Instant centered preview for images, videos, audio, PDF, Markdown/code, and ZIP archive contents (`←`/`→` to step through items).
- **3-Tab Side Inspector (`I`)**:
  - *Details & EXIF*: Photo/GPS metadata, editable caption, *Open with* (click the `★` star to set your default app for an extension), and *Share*.
  - *Tags*: Single or batch tagging, filterable directly from the sidebar.
  - *Time Machine (Versions)*: Up to **30 deduplicated revisions (`CAS SHA-256`)**, named **milestones**, **pure-JS line-by-line text diff**, **Before/After image slider**, and 1-click non-destructive restore.
- **Uploads & Templates**: Drag-and-drop **entire folders** or multi-GB files (automatic resumable `uploadChunked` transfers with a cancellable progress drawer). Create new files from your personal `.templates/` folder.
- **Soft-Lock Presence**: Displays an active-editor indicator when a teammate is currently editing the same shared file.
- **30-Day Trash**: Deleted items move to your isolated user Trash (1-click restore or manual empty; auto-purged after 30 days).

### Customizing Folders with *Dotfiles*
Drop simple text files into any standard (non-E2EE) folder:
- `.title` — Custom folder title.
- `.desc` — Header description banner.
- `.comment` — Per-media captions (`photo.jpg = Sunset over the bay`).
- `.bg` / `.theme` — Folder-specific wallpaper or theme override.
- `.private` / `.password` — Hide folder from public visitors or lock it with a password.

---

## 4. Built-in Applications

- **Calendar (`apps/calendar/`)**: 4 views (Month, Week, Day, Agenda), RFC 5545 recurrence (`BYDAY` weekdays, `EXDATE` exclusions, single-occurrence split edits), `.ics` import/export, external iCal subscriptions, internal invites with **RSVP**, **public booking pages (`/book/<token>`)**, and read-only iCal feeds (`/cal/<token>.ics`).
- **Image, Video & Audio Players**: 10x Deep Zoom, rotation, color filters, `.vtt`/`.srt` subtitles, playback speed, PiP, multi-screen video wall, Canvas audio spectrum analyzer, and ID3 tags.
- **Document Viewer & Editor**: Native PDF viewer, live split **Markdown** editor, LaTeX preview, and syntax-highlighted source code editor.
- **Archive Manager & Maps**: Browse/extract/create ZIP/TAR/7Z/RAR; self-hosted Leaflet GPS maps with clustering and chronological tracks.
- **Tribune Libre**: Real-time community chat (clocks, threading, Totoz, temporary media, scheduled posts).
- **Calculator & 2D Plotter / Autorun Studio / Games**: Scientific & Programmer calculator, multi-curve 2D plotter, media timelines, and 5 retro games (**Checkers 10×10 & 8×8**, **8 Queens**, **Foot Pong**, **Towers of Hanoi**, **Pipe Connect**).
- **Web / WASM Apps (Craft suite, etc.)**: Open and save files directly in your Atelier workspace through the bidirectional VFS bridge.

---

## 5. Using the AI Agent ("Companion" — `Ctrl+K` / `Alt+Space`)

- **Multi-Window Hub & Attached Context**: Drag-and-drop files/folders into the Companion or type `@filename` to attach context. The Companion inspects your open windows (Explorer, Documents, Calendar, Maps, Games, WASM Craft apps) and executes app-specific tools.
- **3 Autonomy Levels**:
  1. *Read-Only*: Analyzes, summarizes, and answers without mutating any data.
  2. *Assisted (HITL — Default)*: Prompts for explicit confirmation before writing files, moving items, or creating calendar events.
  3. *Autonomous*: Runs allowed actions on the active app (permanent deletion is always forbidden for the AI).
- **Quotas & FinOps**: Track usage in real time via SVG circular gauges (5h / 24h / 7d windows) and BYOK spend telemetry.
- **In E2EE Mode**: When *Sovereign AI* is active, third-party cloud LLMs are blocked from reading encrypted vault documents; only local Ollama/LAN models or cryptographically attested GPU TEE enclaves are permitted.

---

## 6. Sharing, Client Delivery Galleries & Zero-Knowledge Links (`#k=`)

Right-click any folder or file → **Share**:

### A. Internal User & Group Shares (Mounted Drives)
Share a folder with a user or group in **Read** or **Write** mode — it mounts directly in their Explorer sidebar and optionally on their Desktop.

### B. Signed Links & Client Delivery Gallery Mode (`/s/<token>`)
Built for photographers, studios, and agencies (unencrypted folders):
- Select **Client Delivery Gallery**, choose the default layout (**Mosaic / Polaroid / Cinema**), optional password, expiration, download cap, and welcome message.
- **Dynamic Watermarking & HD Protection**: Configure watermark text (e.g., `© Studio Lumière`), placement (*Diagonal*, *Tiled anti-crop*, *Center*, *Bottom Right*), and opacity (10–90%), and uncheck *Allow HD originals* to strictly enforce `HTTP 403` on HD files and ZIPs until client approval/payment.
- **Client Experience**: Clients open `/s/<token>` in a clean White-Label portal without WebOS chrome, pick favorites ❤️, assign 1–5 ★ ratings, leave timestamped comments, and click **Submit Selection** (optionally locking further edits).
- **Photographer Proofing Review**: Open *Share → ❤️ Proofing* to inspect all favorites & comments, copy the **Lightroom / Capture One filename list** in 1 click, and toggle **Unlock HD Downloads** to enable selective **HD ZIP downloads** (favorites only or full gallery).

### C. Zero-Knowledge E2EE Public Sharing (`/s/<token>#k=...`)
When sharing a **folder or file from an E2EE account**:
- Your browser unwraps only the per-file `DEK`s inside the shared path (never exposing your master `homeFolderKey` or any other folder) and seals them under a random 256-bit key embedded in the **URL `#k=...` fragment**.
- **The `#k=...` fragment is never transmitted to the server.** Copy the complete link immediately upon creation (it cannot be recovered after reloading; if lost, revoke the link and create a new one).
- Recipients open `/s/<token>#k=...` and decrypt **photos, videos, audio, PDFs, text/Markdown, and any documents** locally via WebCrypto, with individual decrypted downloads and **100% client-side ZIP generation**. *(Server watermarking is automatically disabled for Zero-Knowledge shares.)*

---

## 7. Post-Quantum Zero-Knowledge E2EE Vault

When your administrator enables **Zero-Knowledge E2EE** on the instance:
1. **Setup**: Choose a strong **vault passphrase** and **safely store your Recovery Key** (it is the only way to recover your vault if you forget your passphrase).
2. **Transparent Usage**: Once unlocked, Explorer, Image Viewer, Video/Audio players, Document Viewer/Editor, and WASM apps transparently encrypt and decrypt `ATE2` files in RAM.
3. **Encrypted Search & Thumbnails**: Thumbnails and search indexes are encrypted locally inside IndexedDB and wiped on lock.
4. **Locking**: Click the E2EE padlock in the taskbar (or log out) to immediately zero all cryptographic keys in RAM.

---

## 8. Cloud Volumes, Archive Importers & WebDAV Mounting

- **Cloud Volumes (`ext://`)**: Browse and manage mounted **S3 / R2 / MinIO / GCS**, **Azure Blob**, **Dropbox**, **OneDrive / SharePoint**, **Google Drive**, **FTPS / SFTP**, **WebDAV**, or **Remote Git** volumes right from the Explorer sidebar.
- **1-Click Portability Importers** (*Control Panel → Storage & Cloud*):
  - **Archive Importer**: Import **Google Takeout**, **Meta / Facebook / Instagram**, or **Apple iCloud** ZIP/TGZ archives while preserving EXIF metadata and original capture timestamps.
  - **Google Photos Picker**: Pick photos/videos directly from Google Photos into your Atelier folder.
- **Native WebDAV Mounting (`/dav/`)** *(standard storage mode)*: Create an **App Password** under *Control Panel → Security*, then mount `https://<your-domain>/dav/` in Windows Explorer, macOS Finder (`⌘K`), or Linux.

---

## 9. Privacy, Active Sessions & GDPR Data Portability

Under **Control Panel → Security**:
- **Active Sessions**: Inspect signed-in devices and remotely revoke individual sessions or sign out all other devices.
- **Signed GDPR Account Export (`/e/<token>`)**: Generate a time-limited ZIP export (6h / 24h / 72h) containing your sanitized profile and complete personal drive, verify its `SHA-256` digest, and confirm receipt to immediately purge the archive from disk.
- **Self-Service Account Deletion**: Protected by password + 2FA + explicit confirmation, automatically generating your signed export ZIP before erasing any data.

---

## 10. Essential Keyboard Shortcuts

| Shortcut | Action |
|---|---|
| `Ctrl+Shift+P` | Open **Command Palette** |
| `Ctrl+K` / `Alt+Space` | Toggle **AI Companion** |
| `Space` | **Quick Look** (instant multi-format preview) |
| `F2` / `F3` / `F5` | Rename / Dual-Pane Commander / Refresh |
| `Ctrl+T` / `Ctrl+W` | New tab / Close active tab (Explorer) |
| `Ctrl+L` / `Ctrl+Shift+F` | Edit address bar / Multi-criteria search |
| `Alt+←` / `Alt+→` / `Alt+↑` | Back / Forward / Parent folder |
| `Ctrl+A` / `C` / `X` / `V` | Select all / Copy / Cut / Paste |
| `Delete` / `I` / `Esc` | Move to Trash / Side Inspector / Clear or close |
| `←` `→` / `F` *(Delivery Gallery)* | Previous / next item / Toggle favorite ❤️ |
