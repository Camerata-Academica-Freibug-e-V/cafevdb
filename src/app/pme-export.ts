/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2024-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * @file
 *
 * PME table epxort.
 */

import { translate as t } from '@nextcloud/l10n';
import { appName, appPrefix } from '../config.ts';
import { PmeExportService } from '../services/mountable-pme-export.ts';
import * as Notification from './notification.ts';

const pmeExportMenu = function(containerSel = '#' + appPrefix('page-body')) {
  document.querySelectorAll(containerSel).forEach((container) => {
    container.querySelectorAll<HTMLButtonElement>('button.pme-export-menu-placeholder').forEach((button) => {
      const mount = async () => PmeExportService.create(button).ready;
      mount().catch((error: unknown) => {
        console.error('Unable to mount the PME export menu', error);
        Notification.show(t(appName, 'Unable to initialize the export menu.'), { timeout: 15 });
      });
    });
  });
};

export default pmeExportMenu;
