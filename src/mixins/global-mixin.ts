/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translatePlural as n, translate as t } from '@nextcloud/l10n';
import { appName } from '../config.ts';

export const mixin = {
  data() {
    return { appId: appName };
  },
  // $t and $n are needed by the code borrowed from the calendar app.
  methods: { t, n, $t: t, $n: n },
};
