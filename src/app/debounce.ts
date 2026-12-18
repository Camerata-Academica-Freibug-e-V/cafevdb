/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2023, 2025 Claus-Justus Heine <himself@claus-justus-heine.de
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import debounceFunction from 'debounce';

const debounceInterval = 300;

// eslint-disable-next-line @typescript-eslint/no-explicit-any
type AnyFunction = (..._arguments: readonly any[]) => unknown;

const debounce = function<F extends AnyFunction>(handler: F) {
  return debounceFunction(handler, debounceInterval, { immediate: true });
};

export default debounce;
