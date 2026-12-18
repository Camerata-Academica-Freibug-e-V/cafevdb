/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020, 2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Remove all non-prototype properties from the given object.
 *
 * @param object The object to empty.
 *
 * @return The given object for convenience.
 */
function clearObject(object: Record<string|number|symbol, unknown>) {
  Object.keys(object).forEach(function(key) {
    delete object[key];
  });
  return object;
}

export default clearObject;
