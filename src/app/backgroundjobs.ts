/*!
 * SPDX-FileCopyrightText: 2011-2013, 2020-2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCurrentUser } from '@nextcloud/auth';
import axios from '@nextcloud/axios';
import { END_POINT } from '../../build/ts-types/php-modules/Controller/BackgroundJobController.ts';
import { isAxiosError } from '../toolkit/types/axios-type-guards.ts';
import generateAppUrl from '../toolkit/util/generate-url.ts';

import '../legacy/nextcloud/jquery/requesttoken.js';

const cloudUser = getCurrentUser();

const control = {
  timer: false as false|NodeJS.Timeout,
  interval: 600,
};

const url = generateAppUrl(END_POINT);
const debitMandatesUrl = generateAppUrl('backgroundjob/debit-mandates');

const runner = async function() {
  if (cloudUser) {
    console.info('Triggering background jobs.');
    void axios.post(debitMandatesUrl).catch((error: unknown) => {
      if (!isAxiosError(error) || error.status !== 403) {
        console.error('Failed refreshing debit-mandate storage', error);
      }
    });
    try {
      await axios.get(url);
      console.info('Successful return from background jobs.');
    } catch (error) {
      if (!isAxiosError(error) || !(error.status === 429 || error.status === 403)) {
        console.info('Failed running background jobs', error);
      }
    } finally {
      control.timer = setTimeout(runner, control.interval * 1000);
    }
  } else if (control.timer !== false) {
    clearTimeout(control.timer);
    control.timer = false;
    console.info('Stopped background jobs.');
  }
};

const start = function() {
  if (cloudUser) {
    control.timer = setTimeout(runner, control.interval * 1000);
    console.info('Started background jobs.');
    runner();
  } else if (control.timer !== false) {
    clearTimeout(control.timer);
    control.timer = false;
    console.info('Stopped background jobs.');
  }
};

export default start;
