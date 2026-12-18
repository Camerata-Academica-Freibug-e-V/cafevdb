/*!
 * SPDX-FileCopyrightText: 2023, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export const cloudVersion = OC.config.versionstring.split('.').map((x: string|number) => +x);
const cloudVersionClasses = [
  'cloud-version',
  'cloud-version-major-' + cloudVersion[0],
  'cloud-version-minor-' + cloudVersion[1],
  'cloud-version-patch-' + cloudVersion[2],
];

export default cloudVersionClasses;
