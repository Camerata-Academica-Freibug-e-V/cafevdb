<template>
  <AdminSettingsTab :entry="entry"
                    :groups="groups"
                    @error="emit('error', $event)"
                    @saved="onSaved"
  >
    <template #share-owner-password>
      <div class="admin-actions">
        <NcPasswordField v-model="shareOwnerPassword" :label="t(appId, 'Share-owner password')" autocomplete="new-password" />
        <NcButton :disabled="runningPasswordAction" @click="generateShareOwnerPassword">
          {{ t(appId, 'Generate') }}
        </NcButton>
        <NcButton variant="primary" :disabled="runningPasswordAction" @click="changeShareOwnerPassword">
          {{ t(appId, 'Change') }}
        </NcButton>
      </div>
      <NcNoteCard v-if="passwordMessage" :type="passwordError ? 'error' : 'success'">
        {{ passwordMessage }}
      </NcNoteCard>
    </template>
    <template #[`after-${PO_BOX_FOLDER}`]="{ settings }">
      <div class="po-box-details">
        <template v-if="poBoxSubFolderPath(settings, poBoxIncomingFolderName)">
          <!-- TRANSLATORS: Heading introducing the display of the shared PO-box incoming folder. -->
          <div>{{ t(appId, 'PO Box incoming') }}: <code>{{ poBoxSubFolderPath(settings, poBoxIncomingFolderName) }}</code></div>
          <!-- TRANSLATORS: Heading introducing the display of the shared PO-box outgoing folder. -->
          <div>{{ t(appId, 'PO Box outgoing') }}: <code>{{ poBoxSubFolderPath(settings, poBoxOutgoingFolderName) }}</code></div>
          <div v-if="poBoxShareLink">
            <!-- TRANSLATORS: Heading introducing the display of the public share web-link for the PO-box incoming folder. -->
            {{ t(appId, 'Public share link of the incoming folder') }}:
            <a :href="poBoxShareLink" target="_blank" rel="noopener noreferrer">{{ poBoxShareLink }}</a>
          </div>
        </template>
      </div>
    </template>
    <template #members-as-cloud-users>
      <ConnectorAccount :account="state?.[CLOUD_CONNECTOR_ACCOUNT]" @error="emit('error', $event)" />
      <NcNoteCard type="info">
        {{ t(appId, 'The views account and password are shared with the members app and, when permitted, configured in user_sql. The account host is the host part of the MariaDB account, not the database server address.') }}
      </NcNoteCard>
      <NcNoteCard v-for="(requirement, index) in cloudUserRequirements" :key="index" type="info">
        {{ requirement }}
      </NcNoteCard>
      <div class="admin-actions">
        <NcButton :disabled="runningAction || !viewsDatabase" @click="runAction('userSqlBackendRecreateViews')">
          {{ t(appId, 'Recreate cloud-user views') }}
        </NcButton>
        <NcButton :disabled="runningAction || !viewsDatabase" @click="runAction('musicianPersonalizedViewsRecreateViews')">
          {{ t(appId, 'Recreate personalized views') }}
        </NcButton>
      </div>
      <NcNoteCard v-if="actionMessage" :type="actionError ? 'error' : 'success'">
        {{ actionMessage }}
      </NcNoteCard>
      <NcNoteCard v-if="actionHints.length" type="warning">
        {{ actionHints.join(' ') }}
      </NcNoteCard>
      <slot name="userBackend" />
    </template>
    <template #wopi-credentials-view>
      <ConnectorAccount setting="wopiConnectorCredentials" :account="state?.[WOPI_CONNECTOR_ACCOUNT]" @error="emit('error', $event)" />
      <div class="admin-actions">
        <NcButton v-if="wopiViewEnabled" :disabled="runningWopiAction" @click="recreateWopiView">
          {{ t(appId, 'Regenerate WOPI access views') }}
        </NcButton>
      </div>
      <NcNoteCard v-if="wopiActionMessage" :type="wopiActionError ? 'error' : 'success'">
        {{ wopiActionMessage }}
      </NcNoteCard>
    </template>
  </AdminSettingsTab>
</template>

<script setup lang="ts">
import type { WOPI_CREDENTIALS_VIEW_DATABASE } from '../../../build/ts-types/php-modules/Settings/OrchestraSettingsInitialState.ts'
import type { AdminSettingField, AdminSettingGroup } from './AdminSettingsTab.vue'
import type { TabEntry } from './settings-tree.ts'

import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcNoteCard, NcPasswordField } from '@nextcloud/vue'
import { subscribe, unsubscribe } from '@rotdrop/async-nextcloud-event-bus'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import AdminSettingsTab from './AdminSettingsTab.vue'
import ConnectorAccount from './ConnectorAccount.vue'
import {
  BALANCES_FOLDER,
  CALENDAR_KEY_POSTFIX,
  CALENDARS,
  DOCUMENT_TEMPLATES_FOLDER,
  EVENT_DURATION_KEY,
  FINANCE_FOLDER,
  GENERAL_ADDRESS_BOOK_KEY,
  MUSICIANS_ADDRESS_BOOK_KEY,
  PO_BOX_FOLDER,
  PROJECT_PARTICIPANTS_FOLDER,
  PROJECT_POSTERS_FOLDER,
  PROJECT_PUBLIC_DOWNLOADS_FOLDER,
  PROJECTS_FOLDER,
  SHARE_OWNER_KEY,
  SHARE_OWNER_PASSWORD_KEY,
  SHARED_FOLDER,
  TRANSACTIONS_FOLDER,
} from '../../../build/ts-types/php-modules/Settings/ConfigConstants.ts'
import {
  CLOUD_CONNECTOR_ACCOUNT,
  CLOUD_USER_REQUIREMENTS,
  CLOUD_USER_VIEWS_DATABASE,
  PO_BOX_INCOMING_FOLDER_NAME,
  PO_BOX_OUTGOING_FOLDER_NAME,
  POSTBOX_FOLDER_SHARE_LINK,
  SECTION_ADMIN_SETTINGS,
  WOPI_CONNECTOR_ACCOUNT,
  WOPI_CREDENTIALS_VIEW_ENABLED,
} from '../../../build/ts-types/php-modules/Settings/OrchestraSettingsInitialState.ts'
import { appName as appId } from '../../config.ts'
import { PO_BOX_FOLDER_NAMES_CHANGED } from '../../event-bus-events.ts'
import { getAdminSetting, setAdminSetting } from '../../services/admin-settings.ts'
import { handleSettingError } from '../../services/setting-feedback.ts'
import getInitialState from '../../toolkit/util/initial-state.ts'

const props = defineProps<{ entry: TabEntry }>()
const emit = defineEmits<{ error: [error: Error] }>()
const state = getInitialState<{
  [CLOUD_USER_REQUIREMENTS]?: { hints?: string[] }|string[]
  [CLOUD_USER_VIEWS_DATABASE]?: string
  [CLOUD_CONNECTOR_ACCOUNT]?: { user?: string, accountHost?: string }
  [WOPI_CONNECTOR_ACCOUNT]?: { user?: string, accountHost?: string }
  [WOPI_CREDENTIALS_VIEW_ENABLED]?: boolean|string
  [WOPI_CREDENTIALS_VIEW_DATABASE]?: string
  [SHARED_FOLDER]?: string
  [PO_BOX_INCOMING_FOLDER_NAME]?: string
  [PO_BOX_OUTGOING_FOLDER_NAME]?: string
  [POSTBOX_FOLDER_SHARE_LINK]?: string
}>({ section: SECTION_ADMIN_SETTINGS, defaults: {} })
const viewsDatabase = ref(String(state?.[CLOUD_USER_VIEWS_DATABASE] ?? '').trim())
const wopiViewEnabled = ref(state?.[WOPI_CREDENTIALS_VIEW_ENABLED] === true || state?.[WOPI_CREDENTIALS_VIEW_ENABLED] === 'on')
const poBoxIncomingFolderName = ref(String(state?.[PO_BOX_INCOMING_FOLDER_NAME] ?? ''))
const poBoxOutgoingFolderName = ref(String(state?.[PO_BOX_OUTGOING_FOLDER_NAME] ?? ''))
const poBoxShareLink = ref(String(state?.[POSTBOX_FOLDER_SHARE_LINK] ?? ''))
const onPoBoxFolderNamesChanged = (names: { incoming: string, outgoing: string }) => {
  poBoxIncomingFolderName.value = names.incoming
  poBoxOutgoingFolderName.value = names.outgoing
}
onMounted(() => subscribe(PO_BOX_FOLDER_NAMES_CHANGED, onPoBoxFolderNamesChanged))
onBeforeUnmount(() => unsubscribe(PO_BOX_FOLDER_NAMES_CHANGED, onPoBoxFolderNamesChanged))
let sharedFolderName: unknown = state?.[SHARED_FOLDER]
const onSaved = (key: string, value: unknown, data: Record<string, unknown>) => {
  if (key === SHARED_FOLDER) {
    if (value !== sharedFolderName) {
      poBoxShareLink.value = ''
    }
    sharedFolderName = value
  } else if (key === PO_BOX_FOLDER) {
    poBoxShareLink.value = String(data.url ?? '')
  }
  if (key === 'cloudUserViewsDatabase') {
    viewsDatabase.value = String(value ?? '').trim()
  } else if (key === 'wopiCredentialsViewEnabled') {
    wopiViewEnabled.value = value === true || value === 'on'
  }
}
const cloudUserRequirements = computed(() => {
  const requirements = state?.[CLOUD_USER_REQUIREMENTS]
  if (Array.isArray(requirements)) {
    return requirements
  }
  return requirements?.hints ?? []
})
const field = (
  key: string,
  label: string,
  type: AdminSettingField['type'] = 'text',
): AdminSettingField => ({ key, label, type })
const group = (
  index: number,
  fallback: string,
  fields: AdminSettingField[],
  slot?: string,
): AdminSettingGroup => ({
  id: props.entry.children[index]?.id ?? `group-${index}`,
  name: props.entry.children[index]?.name ?? fallback,
  fields,
  slot,
})

const calendarKeys = Object.values(CALENDARS).map(({ uri }) => uri + CALENDAR_KEY_POSTFIX)
const folderKeys = [
  SHARED_FOLDER,
  PO_BOX_FOLDER,
  DOCUMENT_TEMPLATES_FOLDER,
  PROJECTS_FOLDER,
  PROJECT_PARTICIPANTS_FOLDER,
  PROJECT_POSTERS_FOLDER,
  PROJECT_PUBLIC_DOWNLOADS_FOLDER,
  FINANCE_FOLDER,
  TRANSACTIONS_FOLDER,
  BALANCES_FOLDER,
]
const displayName = (key: string) => key
  .replace(/Folder$/, '')
  .replace(/([a-z])([A-Z])/g, '$1 $2')
  .replace(/^./, (letter) => letter.toUpperCase())

const folderPart = (saved: Record<string, unknown>, key: string) => String(saved[key] ?? '')
const sharedPrefix = (saved: Record<string, unknown>) => `.../${folderPart(saved, SHARED_FOLDER)}/`
const poBoxSubFolderPath = (saved: Record<string, unknown>, name?: string) => {
  const poBox = folderPart(saved, PO_BOX_FOLDER)
  if (!folderPart(saved, SHARED_FOLDER) || !poBox) {
    return ''
  }
  return `${sharedPrefix(saved)}${poBox}/${name ?? ''}/`
}
const projectPath = (saved: Record<string, unknown>) =>
  `${sharedPrefix(saved)}${folderPart(saved, PROJECTS_FOLDER)}/${t(appId, 'YEAR')}/${t(appId, 'PROJECT')}/`
const financePrefix = (saved: Record<string, unknown>) =>
  `${sharedPrefix(saved)}${folderPart(saved, FINANCE_FOLDER)}/`
const folderAffixes = (key: string): Partial<AdminSettingField> => {
  switch (key) {
    case SHARED_FOLDER:
      return { viewLinkKey: 'sharedFolderLink' }
    case PROJECTS_FOLDER:
      return { prefix: sharedPrefix, suffix: `/${t(appId, 'YEAR')}/${t(appId, 'PROJECT')}/` }
    case PROJECT_PARTICIPANTS_FOLDER:
      return { prefix: projectPath, suffix: `/${t(appId, 'john.doe')}/` }
    case PROJECT_POSTERS_FOLDER:
    case PROJECT_PUBLIC_DOWNLOADS_FOLDER:
      return { prefix: projectPath }
    case TRANSACTIONS_FOLDER:
      return { prefix: financePrefix }
    case BALANCES_FOLDER:
      return {
        prefix: financePrefix,
        suffix: (saved) => `/${folderPart(saved, PROJECTS_FOLDER)}/${t(appId, 'YEAR')}/${t(appId, 'PROJECT')}/`,
      }
    default:
      return { prefix: sharedPrefix }
  }
}

const groups: AdminSettingGroup[] = [
  group(0, t(appId, 'Share owner'), [
    field(SHARE_OWNER_KEY, t(appId, 'Share owner user ID'), 'owner'),
  ], 'share-owner-password'),
  group(1, t(appId, 'Calendars'), [
    ...calendarKeys.map((key) => field(key, displayName(key))),
    field(EVENT_DURATION_KEY, t(appId, 'Default event duration (minutes)'), 'number'),
  ]),
  group(2, t(appId, 'Contacts'), [
    field(GENERAL_ADDRESS_BOOK_KEY, t(appId, 'General address book')),
    field(MUSICIANS_ADDRESS_BOOK_KEY, t(appId, 'Musicians address book')),
  ]),
  group(3, t(appId, 'Shared folder'), folderKeys.map((key) => ({
    ...field(key, displayName(key), 'folder'),
    ...folderAffixes(key),
  }))),
  group(4, t(appId, 'Members as Cloud-Users'), [
    field('importClubMembersAsCloudUsers', t(appId, 'Import club members as cloud users'), 'checkbox'),
    field('musicianPersonalizedViews', t(appId, 'Musician personalized views'), 'checkbox'),
    field('cloudUserViewsDatabase', t(appId, 'Dedicated views database')),
  ], 'members-as-cloud-users'),
  group(5, t(appId, 'WOPI access to DB-Storage'), [
    field('wopiCredentialsViewEnabled', t(appId, 'Enable WOPI access to database storage'), 'checkbox'),
    field('wopiCredentialsViewDatabase', t(appId, 'WOPI views database')),
  ], 'wopi-credentials-view'),
]

const runningAction = ref(false)
const actionMessage = ref('')
const actionHints = ref<string[]>([])
const actionError = ref(false)
const runningWopiAction = ref(false)
const wopiActionMessage = ref('')
const wopiActionError = ref(false)
const shareOwnerPassword = ref('')
const runningPasswordAction = ref(false)
const passwordMessage = ref('')
const passwordError = ref(false)

const generateShareOwnerPassword = async () => {
  runningPasswordAction.value = true
  passwordMessage.value = ''
  passwordError.value = false
  try {
    const response = await getAdminSetting('passwordgenerate')
    shareOwnerPassword.value = String(response.data.value ?? '')
  } catch (error) {
    passwordError.value = true
    passwordMessage.value = t(appId, 'Unable to generate a password.')
    handleSettingError(error, (forwarded) => emit('error', forwarded))
  } finally {
    runningPasswordAction.value = false
  }
}

const changeShareOwnerPassword = async () => {
  runningPasswordAction.value = true
  passwordMessage.value = ''
  passwordError.value = false
  try {
    const response = await setAdminSetting(SHARE_OWNER_PASSWORD_KEY, shareOwnerPassword.value)
    const messages = response.data.messages ?? response.data.message ?? ''
    passwordMessage.value = Array.isArray(messages) ? messages.join(' ') : messages
    if (passwordMessage.value) {
      showSuccess(passwordMessage.value)
    }
    shareOwnerPassword.value = ''
  } catch (error) {
    passwordError.value = true
    passwordMessage.value = t(appId, 'Unable to change the share-owner password.')
    handleSettingError(error, (forwarded) => emit('error', forwarded))
  } finally {
    runningPasswordAction.value = false
  }
}

const runAction = async (endpoint: string) => {
  runningAction.value = true
  actionMessage.value = ''
  actionHints.value = []
  actionError.value = false
  try {
    const response = await setAdminSetting(endpoint)
    actionMessage.value = (response.data.messages ?? []).join(' ')
    actionHints.value = response.data.hints ?? []
    if (actionMessage.value) {
      showSuccess(actionMessage.value)
    }
  } catch (error) {
    actionError.value = true
    actionMessage.value = t(appId, 'Unable to update cloud-user views.')
    handleSettingError(error, (forwarded) => emit('error', forwarded))
  } finally {
    runningAction.value = false
  }
}

const recreateWopiView = async () => {
  runningWopiAction.value = true
  wopiActionMessage.value = ''
  wopiActionError.value = false
  try {
    const response = await setAdminSetting('wopiCredentialsViewRecreateViews')
    wopiActionMessage.value = (response.data.messages ?? []).join(' ')
    if (wopiActionMessage.value) {
      showSuccess(wopiActionMessage.value)
    }
  } catch (error) {
    wopiActionError.value = true
    wopiActionMessage.value = t(appId, 'Unable to regenerate the WOPI credential view.')
    handleSettingError(error, (forwarded) => emit('error', forwarded))
  } finally {
    runningWopiAction.value = false
  }
}
</script>

<style lang="scss" scoped>
.po-box-details {
  flex-basis: 100%;
  color: var(--color-text-maxcontrast);
}

.admin-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: calc(var(--default-grid-baseline) * 2);

  :deep(.input-field) {
    flex: 1 1 14rem;
  }
}
</style>
