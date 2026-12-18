/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import $ from './jquery.ts';

const textLikeInputTypes = [
  'date',
  'datetime',
  'datetime-local',
  'email',
  'month',
  'number',
  'password',
  'search',
  'tel',
  'text',
  'time',
  'url',
  'week',
] as const;

/**
 * Stop enter-keypress from submitting the form if the active element
 * was a text-like input.
 *
 * @param evt jQuery event.
 */
const stopEnterSubmit = function<T extends HTMLElement = HTMLElement>(evt: JQuery.KeyPressEvent<T>|KeyboardEvent) {
  const node = evt.target ?? null;
  if ((evt.which === 13)
      && textLikeInputTypes.findIndex((type) => type === node.type) >= 0) {
    evt.preventDefault();
    evt.stopImmediatePropagation();
    $(node).trigger('blur');
    return false;
  }
  return true;
};

export default stopEnterSubmit;
