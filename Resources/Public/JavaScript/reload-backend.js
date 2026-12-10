import { topWindow } from '@typo3/core/utility/top-window.js';

/**
 * Loads the URL in data-pn-utilities-reload-url in the whole backend window instead of the module
 * frame, so the toolbar and module menu are rebuilt for the user who is now logged in.
 */
function reloadBackend() {
  const element = document.querySelector('[data-pn-utilities-reload-url]');
  if (element instanceof HTMLElement && element.dataset.pnUtilitiesReloadUrl) {
    topWindow.location.href = element.dataset.pnUtilitiesReloadUrl;
  }
}

reloadBackend();
