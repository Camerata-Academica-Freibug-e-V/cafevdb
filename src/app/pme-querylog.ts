/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * @file
 *
 * PME table epxort.
 */

import { awaitEmit } from '@rotdrop/async-nextcloud-event-bus';
import { appPrefix } from '../config.ts';
import { GET_VUE_COMPONENT } from '../event-bus-events.ts';
import { LEGACY_QUERY_LOG } from '../mountable-component-names.ts';
import $ from './jquery.ts';

const vueQueryLogKey = 'vueQueryLog';

const queryLogMenu = async ($queryLogProvider: JQuery) => {
  if ($queryLogProvider.data(vueQueryLogKey)) {
    return false;
  }
  const queryLog = $queryLogProvider.data('queryLog');
  console.info('QUERY LOG', { queryLog });
  const queryLogComponent = await awaitEmit(GET_VUE_COMPONENT, {
    name: LEGACY_QUERY_LOG,
    propsData: { queryLog },
  });
  queryLogComponent.mount($queryLogProvider.find('.vue-mount-point')[0]);
  $queryLogProvider.data(vueQueryLogKey, queryLogComponent);
  return queryLogComponent;
};

const pmeQueryLogMenu = (containerSel?: string) => {
  if (typeof containerSel === 'undefined') {
    containerSel = '#' + appPrefix('page-body');
  }
  const $container = $(containerSel);
  const vueComponents = $container.data('vueComponents') || [];
  if (vueComponents.length === 0) {
    $container.data('vueComponents', vueComponents);
  }
  const $queryLogProvider = $container.find('.query-log');
  $queryLogProvider
    .find('.query-log-trigger')
    .off('click')
    .on('click', function(_event) {
      queryLogMenu($queryLogProvider).then((component) => {
        if (component) {
          vueComponents.push(component);
        }
      });
      return false;
    });
};

export default pmeQueryLogMenu;
