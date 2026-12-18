/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { AppError, ErrorHandler } from '../toolkit/types/errors.ts';

import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import Console from '../util/console.ts';

const storeId = 'error-handler';

export default defineStore(storeId, () => {
  const loggerRef = ref(new Console(storeId));
  const logger = loggerRef.value;

  logger.debug('ERROR HANDLER STORE INIT');

  const errorHandlerStack = ref<ErrorHandler[]>([]);

  const defaultHandler = <E extends AppError>(error: E) => {
    throw error;
  };

  const errorHandler = computed<ErrorHandler>(
    () => errorHandlerStack.value?.[errorHandlerStack.value.length - 1] || defaultHandler,
  );
  // Mmmh. Reactivity. But in principle here we want to have the
  // handler available RIGHT NOW and not only on the next tick ...
  const getHandler = () => errorHandlerStack.value?.[errorHandlerStack.value.length - 1] || null;

  const pushHandler = (handler: ErrorHandler) => {
    errorHandlerStack.value.push(handler);
    logger.debug('ERROR HANDLER PUSH', handler, getHandler());
    return handler;
  };

  const popHandler = () => {
    const handler = errorHandlerStack.value.pop();
    logger.debug('ERROR HANDLER POP', handler, getHandler());
    return handler;
  };

  return {
    logger: loggerRef,
    errorHandlerStack,
    errorHandler,
    pushHandler,
    popHandler,
    getHandler,
  };
});
