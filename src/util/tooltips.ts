/*!
 * SPDX-FileCopyrightText: 2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AxiosResponse } from 'axios';

import axios from '@nextcloud/axios';
import { END_POINT as controllerEndPoint } from '../../build/ts-types/php-modules/Controller/ToolTipsController.ts';
import generateAppUrl from '../toolkit/util/generate-url.ts';
import Console from './console.ts';

export const logger = new Console('TOOLTIPS');

export const tooltip = async (key: string) => {
  try {
    const response = await axios.get(generateAppUrl(`${controllerEndPoint}/{key}`, { key }), { params: { unescaped: true } });
    logger.debug('GOT TOOLTIP', response.data.tooltip || '');
    return response.data.tooltip;
  } catch (e) {
    logger.error('ERROR FETCHING TOOLTIP ' + key, e);
    return '';
  }
};

export const tooltips = async (keys: string[]) => {
  try {
    const response: AxiosResponse<Record<string, string>> = await axios.get(generateAppUrl(controllerEndPoint), {
      params: {
        unescaped: true,
        keys,
      },
    });
    logger.debug('GOT TOOLTIPS', response.data);
    return response.data;
  } catch (e) {
    logger.error('ERROR FETCHING TOOLTIPS', e, keys);
    return {} as Record<string, string>;
  }
};
