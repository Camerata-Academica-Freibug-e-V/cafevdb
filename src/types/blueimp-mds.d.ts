/*!
 * SPDX-FileCopyrightText: 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare module 'blueimp-md5' {
  export default function md5<T extends string>(input: T): string;
}
