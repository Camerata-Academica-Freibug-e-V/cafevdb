/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ErrorContext } from '../toolkit/types/errors.ts';

import { translate as t } from '@nextcloud/l10n';
import { subscribe as asyncSubscribe } from '@rotdrop/async-nextcloud-event-bus';
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { appName } from '../config.ts';
import { SEARCH_DATABASE_ENTITIES } from '../event-bus-events.ts';
import * as EntityRepository from '../toolkit/services/entity-repository.ts';
import { AppError } from '../toolkit/types/errors.ts';
import Console from '../util/console.ts';
import useErrorHandler from './error-handler.ts';

const storeId = 'entities';

export default defineStore(storeId, () => {
  const errorHandlerProvider = useErrorHandler();
  const errorHandler = <E extends Error>(error: E, context: ErrorContext) => {
    if (error instanceof AppError) {
      errorHandlerProvider.errorHandler(error);
    } else {
      const myError = new AppError(context, t(appName, 'Entity Storage Error'), { cause: error });
      console.error('APPERROR', { error: myError });
      errorHandlerProvider.errorHandler(myError);
    }
  };

  const loggerRef = ref(new Console(storeId));
  const logger = loggerRef.value;

  logger.debug('DATABASE ENTITY STORE INIT');

  asyncSubscribe(
    SEARCH_DATABASE_ENTITIES,
    async (event) => {
      try {
        return await EntityRepository.search(event);
      } catch (e) {
        errorHandler(e as Error, event);
        return {} as ReturnType<typeof EntityRepository.search>;
      }
    },
  );

  return {
    loggerRef,
    errorHandler,
    find: EntityRepository.find,
    fetch: EntityRepository.fetch,
    search: EntityRepository.search,
    repositories: EntityRepository.repositories,
  };
});
