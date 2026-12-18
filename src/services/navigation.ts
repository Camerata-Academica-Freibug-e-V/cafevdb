/*!
 * SPDX-FileCopyrightText: 2025 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { emit as coreEmit } from '@nextcloud/event-bus';
import { TOGGLE_NAVIGATION } from '../event-bus-events.ts';

export const toggleNavigation = (open: boolean) => coreEmit(TOGGLE_NAVIGATION, { open });
export const closeNavigation = () => toggleNavigation(false);
export const openNavigation = () => toggleNavigation(true);
