/*!
 * SPDX-FileCopyrightText: 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { emit } from '@rotdrop/async-nextcloud-event-bus';
import { SET_BUSY_FLAG } from '../event-bus-events.ts';

const busyIcon = function(on?: boolean) {
  emit(SET_BUSY_FLAG, { value: !!on });
};

export default busyIcon;
