/*!
 * SPDX-FileCopyrightText: 2024, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { translate, translatePlural } from '@nextcloud/l10n';
import type { AppName } from '../config.ts';

// needs to go to a separate file. Why?

declare module 'vue/types/vue' {
  interface Vue {
    appId: AppName;
    t: typeof translate;
    n: typeof translatePlural;
  }
}

// declare module '@nextcloud/vue' {
//   const NcActions: Vue;
//   export {
//     NcActions,
//   }
// }
