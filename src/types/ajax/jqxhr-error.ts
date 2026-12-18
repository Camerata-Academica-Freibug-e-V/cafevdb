/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type Keyable from '../keyable.d.ts';
import type { NextcloudLogEntry } from './nextcloud-log.ts';

import { isNextcloudLogEntry } from './nextcloud-log.ts';

export type JqXHR<T = unknown> = JQuery.jqXHR<T>;

export class JQueryAjaxError<T = unknown> extends Error {

  constructor(message: string, xhr: JqXHR<T>, html?: string) {
    super(message);
    this.name = 'JQAjaxError';
    this.cause = xhr;
    this.html = html;
  }

  cause: JqXHR<T>;
  html?: string;

}

export interface JqJsonXHR<T = unknown> extends Omit<JqXHR<T>, 'responseJSON'> {
  responseJSON: T;
}

export interface JqHtmlXHR extends Omit<JqXHR<string>, 'responseJSON'> {
  responseText: string; // present unknownway, but so what
}

export interface JQueryAjaxHtmlError<T extends string> extends Omit<JQueryAjaxError<T>, 'html'> {
  html: T;
}

// sparse testing for a jQuery XHR object ...
export const isJqXHR = <T = unknown>(error: unknown): error is JqXHR<T> =>
  (!!error
    && typeof error === 'object'
    && !!(error as Keyable).responseText
    && !!(error as Keyable).status
    && !!(error as Keyable).abort
    && !!(error as Keyable).done
    && !!(error as Keyable).fail);

export const isJqJsonXHR = <T = unknown>(error: unknown): error is JqJsonXHR<T> =>
  isJqXHR(error) && error.responseJSON;

export const isJqHtmlXHR = (error: unknown): error is JqHtmlXHR =>
  isJqXHR(error) && !error.responseJSON && ((error.getResponseHeader('content-type') || '').includes('html'));

export const isJqNextcloudLogEntryXHR = (error: unknown): error is JqJsonXHR<NextcloudLogEntry> =>
  isJqXHR(error) && isNextcloudLogEntry(error.responseJSON);

export const isJQueryAjaxHtmlError = <T extends string>(error: unknown): error is JQueryAjaxHtmlError<T> =>
  error instanceof JQueryAjaxError && !!error.html;
