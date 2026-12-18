/*!
 * SPDX-FileCopyrightText: 2022, 2024-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import pageBusyIcon from './busy-icon.ts';
import modalizer from './modalizer.ts';
import { tableDialogLoadIndicator } from './pme.ts';

/**
 * Switch busy-indicators on or off.
 *
 * @param state The target state.
 *
 * @param [$pmeContainer] PME dialog container, additionally enable
 * its local loading indicator.
 *
 * @param [modal] Whether to lock the UI, defaults to true.
 */
const setBusyIndicators = (state: boolean, $pmeContainer?: JQuery, modal: boolean = true) => {
  if (state) {
    if (modal) {
      modalizer(true);
    }
    if ($pmeContainer) {
      tableDialogLoadIndicator($pmeContainer, true);
    }
    pageBusyIcon(true);
  } else {
    pageBusyIcon(false);
    if ($pmeContainer) {
      tableDialogLoadIndicator($pmeContainer, false);
    }
    if (modal) {
      modalizer(false);
    }
  }
};

export default setBusyIndicators;
