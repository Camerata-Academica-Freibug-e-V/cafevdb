/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
  RouteRecordRaw,
} from 'vue-router';

import Console from '../util/console.ts';

const COMPONENT_NAME = 'AddContactsToProjectRoute';
const logger = new Console(COMPONENT_NAME);

const AddContactsToProject = async () => {
  return import('../components/AddContactsToProject.vue');
};

export const ADD_CONTACTS_TO_PROJECT_NAME = 'AddContactsToProject';

const addContactsToProjectsRoute: RouteRecordRaw = {
  path: 'add-contacts/:addContactsProjectName',
  name: ADD_CONTACTS_TO_PROJECT_NAME,
  component: AddContactsToProject,
  props: (route) => ({ projectName: route.params.addContactsProjectName }),
  beforeEnter: (to, from, _next = () => {}, transition) => {
    logger.info('BEFORE ADD CONTACTS TO PROJECT ENTER', {
      to,
      from,
      transition,
    });
    // preserve the post-data hash
    if (from.query.hash && !to.query.hash) {
      const target = {
        name: to.name!,
        params: to.params,
        query: { ...to.query || {}, hash: from.query.hash },
        replace: transition === 'replace',
      };
      return target;
    }
  },
};

export default addContactsToProjectsRoute;
