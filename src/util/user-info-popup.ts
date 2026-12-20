/*!
 * SPDX-FileCopyrightText: 2022, 2023, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CloudGroup, CloudUser } from '../stores/cloud-users-groups.ts';

import { translatePlural as n, translate as t } from '@nextcloud/l10n';
import { appName } from '../config.ts';

export type UserOption = CloudUser | (Pick<CloudUser, 'id'|'displayname'> & Pick<Partial<CloudUser>, 'email'|'backend'>);

export const userInfoPopup = (userOption: UserOption) => {
  let name = userOption.displayname || userOption.id;
  if (userOption.id !== name) {
    name += ` (${userOption.id})`;
  }
  const additionalInfo: string[] = [];
  if (userOption.email) {
    additionalInfo.push(`${userOption.email}`);
  }
  if (userOption.backend) {
    additionalInfo.push(`${t(appName, 'Provider: {backend}', { backend: userOption.backend })}`);
  }
  const content = `<h4>${name}</h4>` + additionalInfo.join('<br/>');
  return {
    content,
    // placement: 'bottom',
    preventOverflow: false,
    boundariesElement: 'viewport',
    html: true,
    classes: ['vue-tooltip-user-info-popup'],
  };
};

export type GroupOption = CloudGroup | (Pick<CloudGroup, 'id'|'displayname'> & Pick<Partial<CloudGroup>, 'backends'|'usercount'>);

export const groupInfoPopup = (groupOption: GroupOption) => {
  let name = groupOption.displayname || groupOption.id;
  if (groupOption.id !== name) {
    name += ` (${groupOption.id})`;
  }
  const additionalInfo: string[] = [];
  if (groupOption.usercount) {
    additionalInfo.push(t(appName, '#Users: {usercount}', { usercount: String(groupOption.usercount) }));
  }
  if (groupOption.backends) {
    const providers = groupOption.backends;
    additionalInfo.push(
      n(
        appName,
        'Provider: {providers}',
        'Providers: {providers}',
        providers.length,
        { providers: providers.join(', ') },
      ),
    );
  }
  const content = `<h4>${name}</h4>` + additionalInfo.join('<br/>');
  return {
    content,
    // placement: 'bottom',
    preventOverflow: false,
    boundariesElement: 'viewport',
    html: true,
    csstag: ['vue-tooltip-data-popup'],
  };
};
