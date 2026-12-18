/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020, 2021, 2022, 2023, 2024, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export { default as globalState } from './globalstate.ts';
import ImagesLoaded from 'imagesloaded';
import { appName, appPrefix, cloudUser, cloudWebRoot, webRoot } from './config.ts';
import jQuery from './jquery.ts';

import 'jquery-ui';
import 'jquery-ui/ui/effect';
import 'jquery-ui/ui/widgets/dialog';
import 'jquery-ui/ui/widgets/tabs';
import './jquery-chosen.ts';

declare global {
  // eslint-disable-next-line @typescript-eslint/no-namespace
  namespace ImagesLoaded {
    interface ImagesLoadedConstructor {
      makeJQueryPlugin($: JQueryStatic): void;
    }
  }
}

ImagesLoaded.makeJQueryPlugin(jQuery);

// some nextcloud hacks

// still needed for jquery
import '../legacy/nextcloud/jquery/requesttoken.js';
// CSS unrelated to particular modules
import 'oc-fixes.scss';
import 'mobile.scss';
import 'config-check.scss';

const appContainerSelector = [
  '#content.app-' + appName,
  // '#content-vue.content.app-' + appName + ' ' + '#app-content-vue',
  '#content-vue.content.app-' + appName,
].join(',');

export {
  jQuery as $,
  appContainerSelector,
  appName,
  appPrefix,
  cloudUser,
  cloudWebRoot,
  jQuery,
  webRoot,
};
