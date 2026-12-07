/**
 * Atelier by GallusTech - Explorer File Operations Manager (apps/explorer/scripts/explorer-operations.js)
 * Handles item moves, in-place renaming (F2), new file creation, duplication,
 * clipboard copy/cut/paste, path copy, and upload delegation to ExplorerTransfersManager.
 */
(function (window) {
  'use strict';

  class ExplorerOperationsManager {
    constructor(instance) {
      this.inst = instance;
    }

    async moveItems(sourcePaths, targetDir) {
      const paths = Array.isArray(sourcePaths) ? sourcePaths : [sourcePaths];
      const validPaths = paths.filter(p => typeof p === 'string' && p.trim().length > 0);
      if (validPaths.length === 0) return;
      if (typeof targetDir !== 'string') return;

      const canMove = this.inst.state.isAdmin || (this.inst.state.userRights && this.inst.state.userRights.can_move);
      if (!canMove) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_move_denied'), 'error');
        return;
      }

      const cleanTarget = (targetDir === '.' || !targetDir) ? '' : String(targetDir).replace(/\/+$/, '').trim();

      const itemsToMove = validPaths.filter(p => {
        const cleanP = String(p).replace(/\/+$/, '').trim();
        const parts = cleanP.split('/');
        parts.pop();
        const parentDir = parts.join('/');
        return parentDir !== cleanTarget;
      });

      if (itemsToMove.length === 0) return;

      try {
        let success = false;
        let errMsg = null;
        let movedCount = itemsToMove.length;

        if (itemsToMove.length === 1) {
          const json = await window.sys.api.fs.moveItem(itemsToMove[0], cleanTarget);
          if (json && json.success) {
            success = true;
          } else {
            errMsg = json ? json.error : null;
          }
        } else {
          const json = await window.sys.api.fs.moveItem(itemsToMove, cleanTarget);
          if (json && json.success) {
            success = true;
            movedCount = json.moved_count || itemsToMove.length;
          } else {
            let count = 0;
            for (const item of itemsToMove) {
              try {
                const res = await window.sys.api.fs.moveItem(item, cleanTarget);
                if (res && res.success) count++;
                else if (res && res.error) errMsg = res.error;
              } catch (e) {
                errMsg = e.message;
              }
            }
            if (count > 0) {
              success = true;
              movedCount = count;
            }
          }
        }

        if (success) {
          this.inst.clearSelection();
          this.inst.showToast(this.inst.t('clipboard.items_pasted', { count: movedCount }), 'success');

          if (window.EventBus && typeof window.EventBus.emit === 'function') {
            window.EventBus.emit('fs:changed', { action: 'move', sourcePaths: itemsToMove, targetDir: cleanTarget });
          } else if (this.inst.manager && this.inst.manager.instances) {
            this.inst.manager.instances.forEach(inst => {
              inst.loadDirectory(inst.state.currentPath);
            });
          }
        } else {
          this.inst.showToast('⚠️ ' + (errMsg || this.inst.t('api.err_save_failed')), 'error');
        }
      } catch (err) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_network', { message: err.message }), 'error');
      }
    }

    async renameItem(itemPath, currentName = '') {
      if (!itemPath) return;
      const canMove = this.inst.state.isAdmin || (this.inst.state.userRights && this.inst.state.userRights.can_move);
      if (!canMove) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_move_denied'), 'error');
        return;
      }

      const oldName = currentName || String(itemPath).split('/').filter(Boolean).pop() || '';
      if (!window.sys || !window.sys.dialog || typeof window.sys.dialog.prompt !== 'function') return;

      const nextName = await window.sys.dialog.prompt({
        title: this.inst.t('explorer.rename_title'),
        message: this.inst.t('explorer.rename_prompt', { name: oldName }),
        defaultValue: oldName,
        selectStem: true
      });
      if (!nextName || !nextName.trim() || nextName.trim() === oldName) return;

      const cleanNew = nextName.trim();
      try {
        const e2eeSvc = window.sys && window.sys.e2ee;
        const diskBase = String(itemPath).split('/').filter(Boolean).pop() || '';
        const parentDir = String(itemPath).split('/').slice(0, -1).join('/');
        if (e2eeSvc && e2eeSvc.isE2eeActive() && e2eeSvc.isUnlocked()
            && typeof e2eeSvc.isOpaqueBlobName === 'function' && e2eeSvc.isOpaqueBlobName(diskBase)
            && typeof e2eeSvc.updateOpaqueFileMetadata === 'function') {
          const manRes = await e2eeSvc.updateOpaqueFileMetadata(parentDir, diskBase, { name: cleanNew });
          if (manRes && manRes.success) {
            this.inst.showToast(this.inst.t('explorer.rename_success', { name: cleanNew }), 'success');
            if (window.EventBus) {
              window.EventBus.emit('fs:changed', { action: 'rename', source: itemPath, new_name: cleanNew });
            } else {
              await this.inst.loadDirectory(this.inst.state.currentPath);
            }
          } else {
            this.inst.showToast('⚠️ ' + ((manRes && manRes.error) || this.inst.t('api.err_save_failed')), 'error');
          }
          return;
        }
        const json = await window.sys.api.fs.renameItem(itemPath, cleanNew);
        if (json && json.success) {
          this.inst.showToast(this.inst.t('explorer.rename_success', { name: cleanNew }), 'success');
          if (window.EventBus) {
            window.EventBus.emit('fs:changed', { action: 'rename', source: itemPath, new_name: cleanNew });
          } else {
            await this.inst.loadDirectory(this.inst.state.currentPath);
          }
        } else {
          this.inst.showToast('⚠️ ' + ((json && json.error) || this.inst.t('api.err_save_failed')), 'error');
        }
      } catch (err) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_network', { message: err.message }), 'error');
      }
    }

    async renameSelection() {
      const selected = Array.from(this.inst.state.selectedPaths || []);
      if (selected.length !== 1) return;
      const p = selected[0];
      const name = p.split('/').filter(Boolean).pop() || p;
      await this.renameItem(p, name);
    }

    async createNewFile(targetDir = null) {
      const canUpload = this.inst.state.isAdmin || (this.inst.state.userRights && this.inst.state.userRights.can_upload);
      if (!canUpload) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_upload_denied'), 'error');
        return;
      }
      if (!window.sys || !window.sys.dialog || typeof window.sys.dialog.prompt !== 'function') return;

      const filename = await window.sys.dialog.prompt({
        title: this.inst.t('explorer.new_file_title'),
        message: this.inst.t('explorer.new_file_prompt'),
        defaultValue: 'note.md',
        selectStem: true
      });
      if (!filename || !filename.trim()) return;

      const cleanName = filename.trim().replace(/[\/\\]/g, '');
      const destDir = (targetDir !== null && typeof targetDir === 'string') ? targetDir : (this.inst.state.currentPath || '');
      const fullRelPath = destDir ? `${destDir.replace(/\/+$/, '')}/${cleanName}` : cleanName;
      const ext = (cleanName.includes('.') ? cleanName.split('.').pop() : '').toLowerCase();
      const initialContent = ext === 'json' ? '{\n  \n}\n' : (ext === 'md' ? `# ${cleanName.replace(/\.md$/i, '')}\n\n` : '');

      try {
        const res = await window.sys.api.fs.saveTextFile(fullRelPath, initialContent);
        if (res && res.success) {
          this.inst.showToast(this.inst.t('explorer.new_file_created', { name: cleanName }), 'success');
          if (window.EventBus) {
            window.EventBus.emit('fs:changed', { action: 'create_file', dir: destDir, file: fullRelPath });
          } else {
            await this.inst.loadDirectory(this.inst.state.currentPath);
          }
        } else {
          this.inst.showToast('⚠️ ' + ((res && res.error) || this.inst.t('api.err_save_failed')), 'error');
        }
      } catch (err) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_network', { message: err.message }), 'error');
      }
    }

    async openTemplatePickerModal(targetDir = null) {
      const canUpload = this.inst.state.isAdmin || (this.inst.state.userRights && this.inst.state.userRights.can_upload);
      if (!canUpload) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_upload_denied'), 'error');
        return;
      }

      const destDir = (targetDir !== null && typeof targetDir === 'string') ? targetDir : (this.inst.state.currentPath || '');
      const locale = (window.I18nEngine && window.I18nEngine.currentLocale) || 'fr';

      let templates = [];
      try {
        const res = await window.sys.api.get('list_document_templates', { dir: destDir, locale });
        if (res && res.success && Array.isArray(res.templates)) {
          templates = res.templates;
        }
      } catch (err) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_network', { message: err.message }), 'error');
        return;
      }

      if (templates.length === 0) {
        this.inst.showToast(this.inst.t('explorer.tpl_empty'), 'info');
        return;
      }

      const backdrop = document.createElement('div');
      backdrop.className = 'tm-modal-backdrop';
      backdrop.setAttribute('role', 'dialog');
      backdrop.setAttribute('aria-modal', 'true');

      let selectedTpl = templates[0];
      const renderCards = () => templates.map((tpl, idx) => `
        <button type="button" class="tpl-picker-card${tpl.id === selectedTpl.id ? ' active' : ''}" data-tpl-idx="${idx}">
          <span class="tpl-picker-icon">${tpl.icon || '📄'}</span>
          <span class="tpl-picker-info">
            <span class="tpl-picker-title">${this.inst.escapeHtml(tpl.title)}</span>
            <span class="tpl-picker-desc">${this.inst.escapeHtml(tpl.description || tpl.default_name)}</span>
          </span>
          <span class="tpl-picker-badge">${this.inst.escapeHtml(tpl.source === 'builtin' ? this.inst.t('explorer.tpl_source_builtin') : '.templates/')}</span>
        </button>`).join('');

      backdrop.innerHTML = `
        <div class="tm-modal-card tpl-picker-modal">
          <div class="tm-modal-header">
            <div class="tm-modal-title">✨ ${this.inst.escapeHtml(this.inst.t('explorer.tpl_modal_title'))}</div>
            <button type="button" class="tm-modal-close" aria-label="${this.inst.escapeHtml(this.inst.t('common.close'))}">✕</button>
          </div>
          <div class="tpl-picker-body">
            <div class="tpl-picker-hint">${this.inst.escapeHtml(this.inst.t('explorer.tpl_modal_hint'))}</div>
            <div class="tpl-picker-grid">${renderCards()}</div>
            <label class="tpl-picker-name-row">
              <span>${this.inst.escapeHtml(this.inst.t('explorer.tpl_filename_label'))}</span>
              <input type="text" class="tpl-picker-filename-input" value="${this.inst.escapeHtml(selectedTpl.default_name || 'document.md')}" />
            </label>
          </div>
          <div class="tpl-picker-footer">
            <button type="button" class="tpl-btn-cancel">${this.inst.escapeHtml(this.inst.t('common.cancel'))}</button>
            <button type="button" class="tpl-btn-create">✨ ${this.inst.escapeHtml(this.inst.t('explorer.tpl_create_btn'))}</button>
          </div>
        </div>
      `;

      const close = () => { if (backdrop.parentNode) backdrop.parentNode.removeChild(backdrop); };
      backdrop.addEventListener('click', (e) => { if (e.target === backdrop) close(); });
      const closeBtn = backdrop.querySelector('.tm-modal-close');
      const cancelBtn = backdrop.querySelector('.tpl-btn-cancel');
      const createBtn = backdrop.querySelector('.tpl-btn-create');
      const nameInput = backdrop.querySelector('.tpl-picker-filename-input');
      const grid = backdrop.querySelector('.tpl-picker-grid');

      if (closeBtn) closeBtn.onclick = close;
      if (cancelBtn) cancelBtn.onclick = close;

      grid.querySelectorAll('.tpl-picker-card').forEach((card) => {
        card.onclick = () => {
          const idx = parseInt(card.dataset.tplIdx, 10) || 0;
          selectedTpl = templates[idx] || templates[0];
          grid.querySelectorAll('.tpl-picker-card').forEach(c => c.classList.remove('active'));
          card.classList.add('active');
          if (nameInput) nameInput.value = selectedTpl.default_name || 'document.md';
        };
      });

      const submit = async () => {
        const fname = (nameInput ? nameInput.value : '').trim();
        if (!fname || !selectedTpl) return;
        if (createBtn) createBtn.disabled = true;
        try {
          const res = await window.sys.api.post('create_from_template', {
            template_id: selectedTpl.id,
            dir: destDir,
            filename: fname,
            locale
          });
          if (res && res.success) {
            close();
            this.inst.showToast(this.inst.t('explorer.tpl_created_ok', { name: res.file.name }), 'success');
            if (window.EventBus) {
              window.EventBus.emit('fs:changed', { action: 'create_file', dir: destDir, file: res.file.path });
            } else {
              await this.inst.loadDirectory(this.inst.state.currentPath);
            }
          } else {
            if (createBtn) createBtn.disabled = false;
            this.inst.showToast('⚠️ ' + ((res && res.error) || this.inst.t('api.err_save_failed')), 'error');
          }
        } catch (err) {
          if (createBtn) createBtn.disabled = false;
          this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_network', { message: err.message }), 'error');
        }
      };

      if (createBtn) createBtn.onclick = submit;
      if (nameInput) {
        nameInput.addEventListener('keydown', (e) => {
          if (e.key === 'Enter') { e.preventDefault(); submit(); }
          else if (e.key === 'Escape') { e.preventDefault(); close(); }
        });
      }

      document.body.appendChild(backdrop);
      if (nameInput) {
        setTimeout(() => { nameInput.focus(); nameInput.select(); }, 20);
      }
    }

    async duplicateItem(itemPath) {
      if (!itemPath) return;
      const parent = this.inst.stateManager ? this.inst.stateManager.getParentPath(itemPath) : '';
      const targetDir = parent || '';
      const name = String(itemPath).split('/').filter(Boolean).pop() || 'copy';
      const dot = name.lastIndexOf('.');
      const copyName = dot > 0 ? `${name.slice(0, dot)}_copy${name.slice(dot)}` : `${name}_copy`;

      try {
        const res = await window.sys.api.fs.copyItem(itemPath, targetDir, copyName);
        if (res && res.success) {
          this.inst.showToast(this.inst.t('explorer.duplicate_success'), 'success');
          if (window.EventBus) {
            window.EventBus.emit('fs:changed', { action: 'copy', dir: targetDir });
          } else {
            await this.inst.loadDirectory(this.inst.state.currentPath);
          }
        } else {
          this.inst.showToast('⚠️ ' + ((res && res.error) || this.inst.t('api.err_save_failed')), 'error');
        }
      } catch (err) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_network', { message: err.message }), 'error');
      }
    }

    async copyPathToClipboard(path) {
      const text = String(path || '/');
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          await navigator.clipboard.writeText(text);
        }
        this.inst.showToast(this.inst.t('explorer.ctx_path_copied'), 'info');
      } catch (e) { }
    }

    async handleUploadFiles(files, targetDir = null) {
      if (!files || files.length === 0) return;
      if (this.inst.transfersManager && typeof this.inst.transfersManager.enqueueFiles === 'function') {
        return this.inst.transfersManager.enqueueFiles(files, targetDir);
      }

      const canUpload = this.inst.state.isAdmin || (this.inst.state.userRights && this.inst.state.userRights.can_upload);
      if (!canUpload) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_upload_denied'), 'error');
        return;
      }

      const destination = (targetDir !== null && typeof targetDir === 'string') ? targetDir : this.inst.state.currentPath;
      const formData = new FormData();
      formData.append('dir', destination);
      const shouldEncrypt = Boolean(
        window.sys && window.sys.e2ee && typeof window.sys.e2ee.encryptBlobForPath === 'function'
        && window.sys.e2ee.isE2eeActive() && window.sys.e2ee.isUserSpacePath(destination)
      );
      for (let i = 0; i < files.length; i++) {
        if (shouldEncrypt) {
          const encRes = await window.sys.e2ee.encryptBlobForPath(files[i], destination, files[i].name);
          formData.append('files[]', encRes.blob, files[i].name);
        } else {
          formData.append('files[]', files[i]);
        }
      }

      try {
        const json = await window.sys.api.upload('upload_file', formData);
        if (json && json.success) {
          this.inst.showToast(json.message || this.inst.t('api.success_uploaded', { count: files.length }), 'success');
          if (window.EventBus) {
            window.EventBus.emit('fs:changed', { action: 'upload', dir: destination });
          } else {
            await this.inst.loadDirectory(this.inst.state.currentPath);
          }
        } else {
          this.inst.showToast('⚠️ ' + ((json && json.error) || this.inst.t('api.err_upload_failed')), 'error');
        }
      } catch (err) {
        this.inst.showToast('⚠️ ' + this.inst.t('explorer.err_network', { message: err.message }), 'error');
      }
    }

    _collectSelectedClipboardItems() {
      const selectedPaths = Array.from(this.inst.state.selectedPaths || []);
      if (selectedPaths.length === 0) return [];
      const files = this.inst.state.files || [];
      const folders = this.inst.state.directories || this.inst.state.folders || [];
      const items = [];
      selectedPaths.forEach(p => {
        const f = files.find(item => item.path === p);
        const folder = folders.find(item => item.path === p);
        if (f) items.push(f);
        else if (folder) items.push({ ...folder, is_folder: true });
        else items.push({ path: p, name: p.split('/').pop() });
      });
      return items;
    }

    copySelection() {
      const items = this._collectSelectedClipboardItems();
      if (items.length === 0) return;
      if (window.sys && window.sys.clipboard) {
        window.sys.clipboard.copyFiles(items);
        this.inst.showToast(this.inst.t('clipboard.items_copied', { count: items.length }), 'info');
      }
    }

    cutSelection() {
      const items = this._collectSelectedClipboardItems();
      if (items.length === 0) return;
      if (window.sys && window.sys.clipboard) {
        window.sys.clipboard.cutFiles(items);
        this.inst.showToast(this.inst.t('clipboard.items_cut', { count: items.length }), 'info');
      }
    }

    async pasteClipboard() {
      if (!window.sys || !window.sys.clipboard || !window.sys.clipboard.hasData()) return;
      const clip = window.sys.clipboard.paste();
      if (clip.type !== 'files' || !Array.isArray(clip.data) || clip.data.length === 0) return;

      const dest = this.inst.state.currentPath;
      let successCount = 0;
      let lastError = null;

      for (const item of clip.data) {
        const sourcePath = item.path || item;
        try {
          const res = (clip.op === 'cut')
            ? await window.sys.api.fs.moveItem(sourcePath, dest)
            : await window.sys.api.fs.copyItem(sourcePath, dest);
          if (res && res.success) successCount++;
          else if (res && res.error) lastError = res.error;
        } catch (e) {
          lastError = e.message;
        }
      }

      if (clip.op === 'cut' && successCount > 0) {
        window.sys.clipboard.clear();
      }

      if (successCount > 0) {
        this.inst.showToast(this.inst.t('clipboard.items_pasted', { count: successCount }), 'success');
        if (window.EventBus) {
          window.EventBus.emit('fs:changed', { action: clip.op, dir: dest });
        } else {
          await this.inst.loadDirectory(this.inst.state.currentPath);
        }
      } else if (lastError) {
        this.inst.showToast(`⚠️ ${lastError}`, 'error');
      }
    }
  }

  window.ExplorerOperationsManager = ExplorerOperationsManager;
})(window);
