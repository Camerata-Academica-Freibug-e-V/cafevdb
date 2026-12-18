/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020, 2021, 2024-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import * as CAFEVDB from './cafevdb.ts';
import { $, globalState } from './globals.ts';
import * as PHPMyEdit from './pme.ts';

require('project-instrumentation-numbers.scss');

const ready = function(_selector?: string) {
};

const documentReady = function() {

  PHPMyEdit.addTableLoadCallback(
    'project-instrumentation-numbers',
    {
      callback(_template, selector, parameters, resizeCB) {
        if (parameters.reason !== 'dialogOpen') {
          resizeCB();
          return;
        }
        ready(selector);
        resizeCB();
      },
      context: globalState,
    },
  );

  CAFEVDB.addReadyCallback(async () => {
    const $container = $(PHPMyEdit.defaultSelector + '.project-instrumentation-numbers');
    if ($container.length <= 0) {
      return; // not for us
    }
    ready();
  });

};

export { documentReady };
