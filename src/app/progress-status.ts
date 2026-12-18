/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020-2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { EnumProgressStatusOperation } from '../../build/ts-types/php-modules/Controller.ts';
import type { ProgressResponse } from '../../build/ts-types/php-modules/Controller/DTO.ts';
import type { ResponseData } from '../types/ajax/response-data.d.ts';

import { GET_URL, POST_URL } from '../../build/ts-types/php-modules/Controller/ProgressStatusController.ts';
import generateAppUrl from '../toolkit/util/generate-url.ts';
import * as Ajax from './ajax.ts';
import $ from './jquery.ts';

require('progressbar.scss');

let progressTimer: undefined|NodeJS.Timeout;
let progressTimerStopped = true;

type ProgressResponseData = ProgressResponse['data'];

/**
 * Generate a progress-status token with an Ajax-callback.
 *
 * @param target TBD.
 *
 * @param current TBD.
 *
 * @param data TBD.
 */
const createProgressStatus = (target: number, current: number, data?: ProgressResponseData) => {
  const operation: EnumProgressStatusOperation = 'create';
  return $.post(
    generateAppUrl(POST_URL, { operation }),
    { target: target || 100, current: current || 0, data },
  );
};

export interface PollOptions {
  interval: number;
  fail: typeof Ajax.handleError;
  update(id: string|number, current: number, target: number, data?: ProgressResponseData): boolean;
}

/**
 * Poll the given progress-status-id.
 *
 * @param id TBD.
 *
 * @param parameters TBD.
 */
const pollProgressStatus = (id: string, parameters: Partial<PollOptions>) => {
  const defaultPollOptions: PollOptions = {
    update() { return false; },
    fail: Ajax.handleError,
    interval: 800,
  };

  const options: PollOptions = { ...defaultPollOptions, ...parameters };
  const interval = options.interval;

  const poll = function() {
    if (progressTimerStopped) {
      clearTimeout(progressTimer);
      progressTimer = undefined;
      console.info('PROGRESS STOPPED');
      return;
    }
    $.get(generateAppUrl(GET_URL, { id }))
      .done(function(data: ResponseData<ProgressResponse>) {
        clearTimeout(progressTimer);
        progressTimer = undefined;
        if (progressTimerStopped) {
          return;
        }
        if (!Ajax.validateResponse(data, ['id', 'current', 'target', 'data'])) {
          return;
        }
        if (!options.update(data.id, data.current, data.target, data.data)) {
          return;
        }
        if (!progressTimerStopped) {
          progressTimer = setTimeout(poll, interval);
          console.log('FIRED PROGRESS TIMER', progressTimer);
        }
      })
      .fail(function(xhr, status, errorThrown) {
        clearTimeout(progressTimer);
        progressTimer = undefined;
        if (!progressTimerStopped) {
          options.fail(xhr, status, errorThrown);
        }
      });
  };
  progressTimerStopped = false;
  console.info('INIT POLL', id);
  poll();
};

const deleteProgressStatus = function(id: string) {
  const operation: EnumProgressStatusOperation = 'delete';
  return $.post(
    generateAppUrl(POST_URL, { operation }),
    { id },
  );
};

pollProgressStatus.stop = function() {
  progressTimerStopped = true;
};

pollProgressStatus.active = function() {
  return !!progressTimer;
};

export {
  createProgressStatus as create,
  deleteProgressStatus as delete,
  pollProgressStatus as poll,
};
