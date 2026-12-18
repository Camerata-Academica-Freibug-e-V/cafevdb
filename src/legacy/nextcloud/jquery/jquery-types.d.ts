/*!
 * SPDX-FileCopyrightText: 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

interface JQuery<TElement = HTMLElement> {
  readonly _elementType?: TElement;
  imageplaceholder(seed: string, text: string, size: number): void;
  clearimageplaceholder(): void;
}
