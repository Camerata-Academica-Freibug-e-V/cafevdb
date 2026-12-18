/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { RESIZE_TARGET } from '../../build/ts-types/php-modules/Controller/CssClasses.ts';
import { appName } from '../config.ts';
import globalState from './globalstate.ts';
import $ from './jquery.ts';

const delay = 50;

globalState.oldWidth = -1;
globalState.oldHeight = -1;

const getWindowSize = () => {
  return {
    width: (window.innerWidth > 0) ? window.innerWidth : screen.width,
    height: (window.innerHeight > 0) ? window.innerHeight : screen.height,
  };
};

const attachWindowResizeHandler = () => {

  $(window)
    .off('resize.' + appName)
    .on('resize.' + appName, function(event) {
      if (!globalState.windowResizeTimeout) {
        const { width, height } = getWindowSize();
        if (globalState.oldWidth !== width || globalState.oldHeight !== height) {
          console.debug('cafevdb window size change', {
            width,
            height,
            oldWidth: globalState.oldWidth,
            oldHeight: globalState.oldHeight,
            event,
          });
          globalState.windowResizeTimeout = setTimeout(
            function() {
              delete globalState.windowResizeTimeout;
              console.debug('WINDOW TRIGGER RESIZE');
              $(`.${RESIZE_TARGET}, .ui-dialog-content`).trigger('resize.' + appName);
            },
            delay,
          );
          globalState.oldHeight = height;
          globalState.oldWidth = width;
        }
      }
    });
};

$(() => {
  const { width, height } = getWindowSize();
  globalState.oldWidth = width;
  globalState.oldHeight = height;
});

export default attachWindowResizeHandler;
