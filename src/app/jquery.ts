/*!
 * SPDX-FileCopyrightText: 2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// jQuery stuff

import localJQuery from 'jquery';

declare global {
  interface Window {
    jQuery: JQueryStatic;
  }
}

const windowJQuery = window.jQuery;

console.debug('JQUERY INSTANCES window / self', {
  global: windowJQuery?.fn.jquery,
  local: localJQuery.fn.jquery,
  equal: windowJQuery === localJQuery,
});

const $ = localJQuery;

/**
 * Type-guard for JQuery<T>.
 *
 * @param arg TBD.
 */
export function isJQuery(arg: unknown): arg is JQuery {
  return arg instanceof localJQuery;
}

export function jq<T extends HTMLElement = HTMLElement>(arg: JQuery<T>): JQuery<T>;
export function jq<T extends HTMLElement = HTMLElement>(arg: T): JQuery<T>;
export function jq(arg?: string): JQuery;
export function jq<T extends HTMLElement = HTMLElement>(arg?: string|T|JQuery<T>): JQuery;
/**
 * Just keep an existing jQuery object but convert selectors and HTML
 * element to jQuery objects.
 *
 * @param arg The thing to pass-through or wrap into an jQuery object.
 */
export function jq<T extends HTMLElement = HTMLElement>(arg?: string|T|JQuery<T>) {
  return isJQuery(arg)
    ? arg
    : ((typeof arg === 'string') ? $(arg) : arg === undefined ? $() : $(arg));
}

export type JQuerySelect = JQuery<HTMLSelectElement>;

/**
 * @param $arg JQuery object.
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export function isJQuerySelect($arg: any): $arg is JQuerySelect {
  return ($arg as JQuery).is('select');
}

export default localJQuery;
