# 👤 Guide Utilisateur — Atelier by GallusTech

> 🇫🇷 **Français** | [🇬🇧 English](user-guide.en.md) | [🏠 README](../README.md) | [📖 Portail Doc](../DOCUMENTATION.md)

Ce guide explique comment utiliser au quotidien **Atelier by GallusTech** : bureau WebOS, Explorateur de fichiers, Time Machine, Calendrier, Compagnon IA, partages et Galeries de Livraison Client, coffre chiffré de bout en bout (E2EE), WebDAV et droits RGPD.

---

## 1. Premiers Pas, Connexion & Profil

### Modes de connexion
Selon la politique de votre instance, l'écran d'accueil permet de vous connecter par :
- **Identifiant + Mot de passe** (avec code **2FA TOTP** si activé, ou codes de secours à usage unique).
- **Passkey / Clé de sécurité FIDO2 (WebAuthn)** : connexion sans mot de passe par empreinte, Face ID, Windows Hello ou clé physique (YubiKey).
- **SSO OpenID Connect (OIDC)** : bouton de connexion unique (Authentik, Keycloak, Google, Authelia…).
- **Inscription autonome ou lien d'invitation (`?invite=<token>`)** si activés par l'administrateur.

### Visite guidée & Mon Profil
- Au premier lancement, une **visite guidée en 5 étapes** présente le bureau, l'Explorateur, le Compagnon IA et les paramètres (relançable à tout moment depuis le menu d'aide).
- Dans **Panneau de configuration → Sécurité / Mon Profil**, modifiez votre nom d'affichage, votre **avatar** (PNG/JPEG/WebP), votre mot de passe, vos **Passkeys**, votre **2FA TOTP** (QR Code généré 100 % localement) et vos **Mots de passe d'application WebDAV**.

---

## 2. Maîtriser le Bureau WebOS

- **Gestion des fenêtres (`WindowManager`)** : déplacez, redimensionnez, maximisez ou **aimantez (Snapping)** une fenêtre sur les bords/quarts d'écran. Basculez entre plusieurs **Bureaux virtuels** et affichez toutes les fenêtres ouvertes en un clin d'œil via la vue **Exposé**.
- **Icônes, Grille & Lasso** : organisez vos raccourcis bureau sur la grille magnétique ou sélectionnez plusieurs éléments au lasso. Votre bureau est **strictement isolé** de celui des autres utilisateurs.
- **Launchpad, Dock, Widgets & Notifications** : lancez rapidement vos apps depuis le **Launchpad** ou le **Dock**, épinglez des **Widgets** sur le bureau et consultez vos alertes dans le **Centre de notifications**.
- **Palette de commandes (`Ctrl+Shift+P`)** : recherchez et exécutez n'importe quelle application, action système ou fichier indexé (y compris dans l'index chiffré en mode E2EE).
- **Mode Focus / Pomodoro** : minuterie intégrée avec signaux sonores doux générés par Web Audio pour travailler sans distraction.
- **Apparence & Langues** : changez instantanément de thème (`polaroid-classic`, `dark-glass`, `light-minimal`, `cyberpunk`), de style de fenêtres (9 habillages), de fond d'écran et de langue (**FR / EN / JA** via les drapeaux de la barre supérieure) sans recharger la page.

---

## 3. Explorateur de Fichiers & Time Machine

### Profils d'affichage & héritage
Chaque dossier mémorise votre vue préférée et la transmet automatiquement à ses sous-dossiers :
1. **Mode Pro *(Défaut)*** : tableau détaillé (dossiers en premier, tri par Nom/Type/Taille/Date, cases à cocher, badges Tags/GPS/Partage/Verrou).
2. **Mode Vignettes** : grille ou mosaïque d'aperçus ajustables via le curseur en barre d'état.
3. **Mode Multimédia** : cartes Polaroid, bandes vidéo immersives et présentations **Autorun**.

### Navigation, productivité & transferts
- **Onglets (`Ctrl+T` / `Ctrl+W`)**, **Double Volet Commander (`F3`)**, historique (`Alt+←/→/↑`), barre d'adresse éditable (`Ctrl+L`) et renommage direct (`F2`).
- **Quick Look (`Espace`)** : aperçu centré immédiat pour images, vidéos, audio, PDF, Markdown/code et contenu d'archives ZIP (`←`/`→` pour défiler).
- **Inspecteur latéral (`I`) — 3 onglets** :
  - *Détails & EXIF* : métadonnées photo/GPS, légende éditable, *Ouvrir avec* (cliquez sur l'étoile `★` pour définir l'application par défaut d'une extension) et bouton *Partager*.
  - *Tags* : étiquetage unitaire ou par lots, filtrable depuis la barre latérale.
  - *Time Machine (Versions)* : jusqu'à **30 révisions** dédupliquées (`CAS SHA-256`), création de **jalons nommés**, **diff ligne-à-ligne** pour les fichiers texte/code, **slider Avant/Après** pour les images et restauration non-destructive en 1 clic.
- **Téléversements & Modèles** : déposez des **dossiers entiers** ou des fichiers multi-Go (découpage automatique résumable `uploadChunked` avec barre de progression annulable). Créez de nouveaux documents à partir du dossier `.templates/` de votre espace personnel.
- **Soft-Lock (Présence)** : un indicateur de présence prévient lorsqu'un collaborateur édite simultanément le même fichier partagé.
- **Corbeille 30 jours** : chaque suppression déplace les éléments dans votre corbeille isolée (restauration en 1 clic ou vidage manuel ; purge automatique après 30 jours).

### Personnaliser un dossier avec les *dotfiles*
En déposant de simples fichiers texte dans un dossier (hors mode E2EE) :
- `.title` : titre affiché du dossier.
- `.desc` : bannière descriptive en en-tête.
- `.comment` : légendes par média (`photo.jpg = Coucher de soleil`).
- `.bg` / `.theme` : fond d'écran ou thème propre au dossier.
- `.private` / `.password` : dossier masqué (privé) ou protégé par mot de passe.

---

## 4. Applications Intégrées

- **Calendrier (`apps/calendar/`)** : 4 vues (Mois, Semaine, Jour, Agenda), événements récurrents RFC 5545 (jours ouvrés `BYDAY`, exceptions `EXDATE`, édition d'occurrence isolée), import/export `.ics`, abonnements iCal externes, invitations internes avec **RSVP**, **liens publics de prise de rendez-vous (`/book/<token>`)** et flux iCal en lecture seule (`/cal/<token>.ics`).
- **Visionneuse d'Images, Vidéo & Audio** : Deep Zoom 10x, rotation, filtres colorimétriques, sous-titres `.vtt`/`.srt`, vitesse de lecture, PiP, mur vidéo, analyseur de spectre audio et tags ID3.
- **Lecteur & Éditeur de Documents** : lecture PDF, éditeur **Markdown** scindé temps réel, prévisualisation LaTeX et coloration syntaxique de code source.
- **Gestionnaire d'Archives & Cartes** : navigation/extraction/création ZIP/TAR/7Z/RAR ; carte GPS interactive Leaflet avec clusters et tracés chronologiques.
- **Tribune Libre** : salon communautaire temps réel (horloges, réponses, Totoz, médias éphémères, messages programmés).
- **Calculatrice & Traceur 2D / Autorun Studio / Jeux** : calcul scientifique & programmeur, courbes 2D, timelines multimédia, et 5 jeux rétro (**Dames 10×10 / 8×8**, **8 Dames**, **Foot Pong**, **Tours de Hanoï**, **Pipe Connect**).
- **Apps Web / WASM (Craft, etc.)** : ouvrez et enregistrez vos fichiers directement depuis votre espace Atelier grâce au pont VFS bidirectionnel.

---

## 5. Utiliser l'Agent IA « Compagnon » (`Ctrl+K` / `Alt+Espace`)

- **Ciblage Multi-Fenêtres & Contexte Attaché** : glissez-déposez des fichiers/dossiers dans le Compagnon ou tapez `@nom_fichier` pour attacher du contexte. Le Compagnon voit vos fenêtres ouvertes (Explorateur, Documents, Calendrier, Cartes, Jeux, apps WASM Craft) et peut interagir avec elles.
- **3 Niveaux d'Autonomie** :
  1. *Lecture seule* : analyse, résume et répond sans jamais modifier vos fichiers.
  2. *Assisté (HITL — Défaut)* : demande votre confirmation explicite avant toute écriture, déplacement ou création d'événement.
  3. *Autonome* : exécute les actions autorisées sur l'application active (la suppression définitive reste toujours interdite à l'IA).
- **Quotas & Coûts** : consultez vos jauges circulaires SVG (fenêtres 5h / 24h / 7j) et votre consommation BYOK directement dans l'interface du Compagnon.
- **En mode E2EE** : si l'instance bloque les LLM cloud tiers (*IA Souveraine*), seuls les modèles locaux (Ollama/LAN) ou une enclave GPU TEE attestée peuvent traiter des documents issus de votre coffre.

---

## 6. Partages, Galeries de Livraison Client & Partage Zero-Knowledge (`#k=`)

Cliquez droit sur un dossier ou fichier → **Partager** :

### A. Partages internes (Disques montés)
Partagez un dossier avec un utilisateur ou un groupe en **Lecture** ou **Écriture** : il apparaît comme un volume monté dans son Explorateur et (en option) sur son Bureau.

### B. Liens externes & Mode « Galerie de Livraison Client » (`/s/<token>`)
Idéal pour photographes, studios et agences (dossiers non chiffrés) :
- Choisissez le mode **Galerie de Livraison**, le style par défaut (**Mosaïque / Polaroid / Cinéma**), un mot de passe optionnel, une date d'expiration, une limite de téléchargements et un message d'accueil.
- **Protection par filigrane dynamique** : définissez le texte (ex. `© Studio Lumière`), la position (*Diagonal*, *Mosaïque anti-capture*, *Centré*, *Bas droite*) et l'opacité (10–90 %), et désactivez *Autoriser les originaux HD* pour bloquer strictement tout téléchargement HD/ZIP (`HTTP 403`) avant validation ou règlement.
- **Côté client** : votre client ouvre `/s/<token>` dans un portail épuré à vos couleurs (Marque Blanche), choisit ses favoris ❤️, note de 1 à 5 ★, laisse des commentaires horodatés et clique sur **Valider ma sélection** (avec verrouillage optionnel).
- **Côté photographe (Revue Proofing)** : depuis la modale *Partager → ❤️ Proofing*, consultez tous les favoris et commentaires, copiez en 1 clic la **liste des noms de fichiers pour Lightroom / Capture One**, puis cliquez sur **Déverrouiller les téléchargements HD** pour autoriser le **ZIP HD sélectif** (favoris uniquement ou galerie complète).

### C. Partage Public Zero-Knowledge E2EE (`/s/<token>#k=...`)
Lorsque vous partagez un **dossier ou fichier issu d'un compte E2EE** :
- Votre navigateur extrait uniquement les clés `DEK` des fichiers partagés (sans jamais exposer votre clé principale `homeFolderKey`) et place une clé de partage aléatoire dans le **fragment `#k=...`** du lien.
- **Ce fragment `#k=...` n'est jamais envoyé au serveur.** Copiez le lien complet immédiatement après sa création (il ne peut plus être réaffiché après rechargement de la page ; en cas de perte, révoquez le lien et recréez-en un).
- Votre destinataire ouvre le lien `/s/<token>#k=...` : son navigateur déchiffre localement **photos, vidéos, audio, PDF, texte/Markdown et tous types de documents**, avec téléchargement individuel et **création d'archive ZIP 100 % côté client**. *(Le filigrane serveur est automatiquement désactivé en mode Zero-Knowledge.)*

---

## 7. Coffre Chiffré de Bout en Bout (E2EE Post-Quantique)

Si votre administrateur a activé le mode **E2EE Zero-Knowledge** sur l'instance :
1. **Initialisation** : choisissez une **phrase de passe forte** (distincte de votre mot de passe de connexion si vous le souhaitez) et **sauvegardez impérativement votre Clé de Secours** (elle seule permet de récupérer votre coffre en cas d'oubli de phrase de passe).
2. **Usage transparent** : une fois déverrouillé, l'Explorateur, la Visionneuse, les lecteurs vidéo/audio, l'éditeur Markdown/PDF et les apps WASM chiffrent et déchiffrent automatiquement vos fichiers (`ATE2`) en mémoire vive.
3. **Recherche & Miniatures chiffrées** : vos miniatures et votre index de recherche sont stockés chiffrés localement dans IndexedDB et purgés au verrouillage.
4. **Verrouillage** : cliquez sur le cadenas E2EE dans la barre des tâches (ou déconnectez-vous) pour effacer immédiatement toutes les clés de la RAM.

---

## 8. Volumes Cloud, Importateurs & Montage WebDAV

- **Volumes Cloud (`ext://`)** : selon vos droits, connectez ou parcourez vos espaces **S3 / R2 / MinIO / GCS**, **Azure Blob**, **Dropbox**, **OneDrive / SharePoint**, **Google Drive**, **FTPS / SFTP**, **WebDAV** ou **Git distant** directement depuis la barre latérale de l'Explorateur.
- **Importations 1-clic** (*Panneau de configuration → Stockage & Cloud*) :
  - **Importateur d'archives** : importez vos exports **Google Takeout**, **Meta / Facebook / Instagram** ou **Apple iCloud** (ZIP/TGZ) en conservant les dates de prise de vue et métadonnées EXIF.
  - **Google Photos Picker** : sélectionnez directement des photos/vidéos Google Photos pour les importer dans votre dossier Atelier.
- **Montage WebDAV natif (`/dav/`)** *(mode stockage standard)* : générez un **Mot de passe d'application** dans *Panneau de configuration → Sécurité*, puis montez `https://<votre-domaine>/dav/` dans Windows Explorer, macOS Finder (`⌘K`) ou Linux.

---

## 9. Confidentialité, Sessions & Export RGPD

Dans **Panneau de configuration → Sécurité** :
- **Sessions actives** : visualisez vos appareils connectés et révoquez à distance une session ou toutes les autres.
- **Export complet RGPD (`/e/<token>`)** : générez une archive ZIP signée (valide 6h / 24h / 72h) contenant votre profil et l'intégralité de votre espace personnel, vérifiez son empreinte `SHA-256` et confirmez la réception pour purger immédiatement le ZIP du serveur.
- **Suppression autonome de compte** : protégée par mot de passe + 2FA + confirmation explicite, avec génération préalable automatique de votre archive d'export ZIP avant effacement.

---

## 10. Raccourcis Clavier Essentiels

| Raccourci | Action |
|---|---|
| `Ctrl+Shift+P` | Ouvrir la **Palette de commandes** |
| `Ctrl+K` / `Alt+Espace` | Ouvrir / fermer l'Agent IA **Compagnon** |
| `Espace` | **Quick Look** (aperçu instantané multi-formats) |
| `F2` / `F3` / `F5` | Renommer / Double Volet Commander / Actualiser |
| `Ctrl+T` / `Ctrl+W` | Nouvel onglet / Fermer l'onglet actif (Explorateur) |
| `Ctrl+L` / `Ctrl+Shift+F` | Éditer le chemin / Recherche avancée multi-critères |
| `Alt+←` / `Alt+→` / `Alt+↑` | Précédent / Suivant / Dossier parent |
| `Ctrl+A` / `C` / `X` / `V` | Tout sélectionner / Copier / Couper / Coller |
| `Suppr` / `I` / `Échap` | Corbeille / Inspecteur latéral / Fermer ou désélectionner |
| `←` `→` / `F` *(Galerie Livraison)* | Média précédent / suivant / Ajouter aux favoris ❤️ |
