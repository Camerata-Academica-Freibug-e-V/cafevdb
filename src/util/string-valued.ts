/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

type StringWrapper = { value: string };
export type StringValued = string|StringWrapper;

const isStringWrapper = (arg: unknown): arg is StringWrapper =>
  typeof arg === 'object' && !!arg && 'value' in arg && typeof arg.value === 'string';

export function stringValue(): undefined;
export function stringValue(arg: undefined): undefined;
export function stringValue(arg: StringValued): string;
export function stringValue(arg?: StringValued): string|undefined;
/** @param arg TBD. */
export function stringValue(arg?: StringValued) {
  return isStringWrapper(arg) ? arg.value : arg;
}

export default stringValue;
