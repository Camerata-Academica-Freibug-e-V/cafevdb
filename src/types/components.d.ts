/*!
 * SPDX-FileCopyrightText: 2025-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type Vue from 'vue';

export interface LegacyPageActionsMenu extends Vue {
  isOpen: () => boolean;
  openMenu: (x?: number, y?: number) => Promise<unknown>;
  closeMenu: () => Promise<unknown>;
}
