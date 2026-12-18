/*!
 * SPDX-FileCopyrightText: 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export const PERMISSION_NONE = 0;
export const PERMISSION_FRONTEND = 0x01;
export const PERMISSION_ADDRESSBOOK = 0x02;
export const PERMISSION_FILESYSTEM = 0x04;
export const PERMISSION_CALENDAR = 0x08;
export const PERMISSION_FINANCE = 0x10;
export const PERMISSION_MANAGEMENT = 0x20;
export const PERMISSION_EMAIL = 0x40;
export const PERMISSION_ALL = PERMISSION_FRONTEND
  | PERMISSION_ADDRESSBOOK
  | PERMISSION_FILESYSTEM
  | PERMISSION_CALENDAR
  | PERMISSION_FINANCE
  | PERMISSION_MANAGEMENT
  | PERMISSION_EMAIL;

export const authorized = (requestedPermissions: number, availablePermissions: number) => (requestedPermissions === (requestedPermissions & availablePermissions));
