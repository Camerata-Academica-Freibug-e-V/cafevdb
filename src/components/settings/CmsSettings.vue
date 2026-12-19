<template>
  <AdminSettingsTab :entry="entry" :groups="groups" @error="emit('error', $event)" />
</template>

<script setup lang="ts">
import type { AdminSettingField, AdminSettingGroup, AdminSettingOption } from './AdminSettingsTab.vue'
import type { TabEntry } from './settings-tree.ts'

import { translate as t } from '@nextcloud/l10n'
import AdminSettingsTab from './AdminSettingsTab.vue'
import {
  CMS_CATEGORIES,
  CMS_MODULES,
  CMS_PREFIX,
  CMS_TEMPLATES,
} from '../../../build/ts-types/php-modules/Settings/ConfigConstants.ts'
import {
  SECTION_ADMIN_SETTINGS,
  WEB_PAGE_CATEGORIES,
  WEB_PAGE_MODULES,
  WEB_PAGE_TEMPLATES,
} from '../../../build/ts-types/php-modules/Settings/OrchestraSettingsInitialState.ts'
import { appName as appId } from '../../config.ts'
import getInitialState from '../../toolkit/util/initial-state.ts'

const props = defineProps<{ entry: TabEntry }>()
const emit = defineEmits<{ error: [error: Error] }>()
const state = getInitialState<{
  [WEB_PAGE_CATEGORIES]?: Array<{ id: number|string, name: string, level?: number }>
  [WEB_PAGE_TEMPLATES]?: Array<{ id: number|string, name: string }>
  [WEB_PAGE_MODULES]?: Array<{ id: number|string, name: string }>
}>({ section: SECTION_ADMIN_SETTINGS, defaults: {} })
const keyFor = (slug: string) => CMS_PREFIX + slug
  .split('-')
  .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
  .join('')
const field = (key: string, label: string): AdminSettingField => ({
  key,
  label,
  type: 'text',
})
const options = (items: Array<{ id: number|string, name: string, level?: number }> = []): AdminSettingOption[] =>
  items.map(({ id, name, level = 0 }) => ({
    value: id,
    label: `${'   '.repeat(level)}${name} [${id}]`,
  }))
const group = (index: number, fallback: string, fields: AdminSettingField[]): AdminSettingGroup => ({
  id: props.entry.children[index]?.id ?? `group-${index}`,
  name: props.entry.children[index]?.name ?? fallback,
  fields,
})

const groups = [
  group(0, t(appId, 'Redaxo Categories'), CMS_CATEGORIES.map((slug) => ({
    ...field(
      keyFor(slug),
      t(appId, 'Id of Redaxo {slug} Category', { slug: slug.charAt(0).toUpperCase() + slug.slice(1) }),
    ),
    ...(state?.[WEB_PAGE_CATEGORIES]?.length
      ? { type: 'select' as const, options: options(state[WEB_PAGE_CATEGORIES]) }
      : {}),
  }))),
  group(1, t(appId, 'Redaxo Templates'), CMS_TEMPLATES.map((slug) => ({
    ...field(keyFor(slug) + 'Template', t(appId, 'Id of Redaxo {slug} Template', { slug })),
    ...(state?.[WEB_PAGE_TEMPLATES]?.length
      ? { type: 'select' as const, options: options(state[WEB_PAGE_TEMPLATES]) }
      : {}),
  }))),
  group(2, t(appId, 'Redaxo Modules'), CMS_MODULES.map((slug) => ({
    ...field(
      keyFor(slug) + 'Module',
      t(appId, 'Id of Redaxo {slug} Module', { slug: slug.charAt(0).toUpperCase() + slug.slice(1) }),
    ),
    ...(state?.[WEB_PAGE_MODULES]?.length
      ? { type: 'select' as const, options: options(state[WEB_PAGE_MODULES]) }
      : {}),
  }))),
]
</script>
