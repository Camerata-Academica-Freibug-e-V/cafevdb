/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { INode } from '@nextcloud/files';

export type OCA_CAFEVDB = {
  CAFEVDB: {
    node?: INode;
  };
};

declare global {
  interface Window {
    OCA: Record<string, unknown> & OCA_CAFEVDB;
  }
}

export {};
