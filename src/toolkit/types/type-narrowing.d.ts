/*!
 * SPDX-FileCopyrightText: 2024, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare global {
  interface Array<T> {
    includes(searchElement: unknown, fromIndex?: number | undefined): searchElement is T;
    indexOf(searchElement: unknown): number;
  }

  interface ReadonlyArray<T> {
    includes(searchElement: unknown, fromIndex?: number | undefined): searchElement is T;
    indexOf(searchElement: unknown): number;
  }
}

export {};
