/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2023, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ToastOptions } from '@nextcloud/dialogs';

import {
  showMessage,
  TOAST_DEFAULT_TIMEOUT,
  TOAST_PERMANENT_TIMEOUT,
  TOAST_UNDO_TIMEOUT,
} from '@nextcloud/dialogs';
import globalState from './globalstate.ts';

type ToastHandle = ReturnType<typeof showMessage>;

if (globalState.Notification === undefined) {
  globalState.Notification = {
    toasts: [] as ToastHandle[],
  };
}

const toasts = globalState.Notification.toasts;

const hide = function(callback?: () => void) {
  for (const toast of toasts) {
    toast.hideToast();
  }
  toasts.length = 0;
  if (callback) {
    callback();
  }
};

const escapeHTML = function(text: string) {
  return text.toString()
    .split('&').join('&amp;')
    .split('<').join('&lt;')
    .split('>').join('&gt;')
    .split('"').join('&quot;')
    .split('\'').join('&#039;');
};

const tweakTimeout = function(options: ToastOptions) {
  if (options !== undefined && options.timeout !== undefined && options.timeout < 1000) {
    options.timeout *= 1000;
  }
};

const show = function(text: string, options: ToastOptions = {}) {
  console.info('TOAST', { text });
  tweakTimeout(options);
  options.timeout = options.timeout ?? TOAST_PERMANENT_TIMEOUT;
  const toast = showMessage(escapeHTML(text), options);
  toasts.push(toast);
  console.info('SHOW TOAST', toast);
  return toast;
};

const showHtml = function(text: string, options: ToastOptions = {}) {
  console.info('TOAST', { text });
  options.isHTML = true;
  tweakTimeout(options);
  options.timeout = options.timeout ?? TOAST_PERMANENT_TIMEOUT;
  const toast = showMessage(text, options);
  toasts.push(toast);
  return toast;
};

const showTemporary = function(text: string, options: ToastOptions = {}) {
  console.info('TOAST', { text });
  tweakTimeout(options);
  options.timeout = options.timeout ?? TOAST_DEFAULT_TIMEOUT;
  return options.isHTML
    ? showMessage(text, options)
    : show(text, options);
};

/**
 * Display the given messages as "toasts".
 *
 * @param messages TBD.
 *
 * @param options In particular the "timeout" property is
 * interesting.
 */
function messages(messages: undefined|string|string[], options: ToastOptions = {}) {
  const defaultOptions = {
    timeout: TOAST_UNDO_TIMEOUT,
  };
  options = { ...defaultOptions, ...options };
  if (messages !== undefined) {
    if (!Array.isArray(messages)) {
      messages = [messages];
    }
    for (const message of messages) {
      if ('' + message?.trim() !== '') {
        showHtml(message, options);
      }
    }
  }
  return messages ?? [];
}

export {
  hide,
  messages,
  show,
  showHtml,
  showTemporary,
};
