/*!
 * SPDX-FileCopyrightText: 2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { EnumMusiciansSearchScope } from '../../build/ts-types/php-modules/Controller.ts';
import type { FrontEndEntity } from '../toolkit/services/entity-factory.ts';

import { defineStore } from 'pinia';
import { ref } from 'vue';

export const usePersistentDataStore = defineStore('parsistent-data', () => {

  // set of already loaded selectable musicians
  const selectMusicians = ref<Partial<Record<EnumMusiciansSearchScope, Record<number, Record<number, FrontEndEntity<'Musician'>>>>>>({});

  return { selectMusicians };
});
