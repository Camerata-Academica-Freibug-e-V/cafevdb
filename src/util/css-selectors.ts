/*!
 * SPDX-FileCopyrightText: 2021, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

const nonTextInputTypes = [
  'checkbox',
  'radio',
  'file',
  'button',
  'image',
  'reset',
  'submit',
] as const;

const nonTextInputSelector = nonTextInputTypes.map((type) => `[type=${type}]`).join();
const textInputSelector = `:not(${nonTextInputSelector})`;

const textElementSelector = [
  'input' + textInputSelector,
  'input[type="hidden"]',
  'textarea',
].join();

export {
  nonTextInputSelector,
  textElementSelector,
  textInputSelector,
};
