/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare module '@nextcloud/files' {

  /**
   * Incomplete interface for OC dot Files dot FileInfo which is actually a
     constructor for this thing. See core/src/files/fileinfo.js
   */
  export interface LegacyFileInfo {
    id: number;
    mimetype: string;
    path: string;
    name: string;
    type: 'dir'|'file';
    permissions: number;
    mountType: string;
    isDirectory: () => boolean;
    canEdit: () => boolean;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    get: (key: string) => any;
    // ... and a couple of other properties
  }
}

export {};
