/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { DualListboxComponentProps } from './types/dual-listbox.ts';
import type { EmailFormEnvelopeProps } from './types/email-form-envelope.ts';
import type { LegacySqlQueryLogItem } from './types/legacy-query-log.d.ts';
import type { PmeExportMenuComponentProps } from './types/pme-export-menu.ts';
import type { PmeNavigationSelectComponentProps } from './types/pme-navigation-select.ts';
import type { VueSelectComponentProps } from './types/vue-select.ts';

export const DUAL_LISTBOX = 'DualListbox';
export const EMAIL_FORM_ENVELOPE = 'EmailFormEnvelope';
export const DOKU_WIKI_WRAPPER = 'DokuWikiWrapper';
export const DONATION_RECEIPTS_ACTION_MENU = 'DonationReceiptsActionMenu';
export const INVOICE_ACTIONS_MENU = 'InvoiceActionsMenu';
export const LEGACY_QUERY_LOG = 'LegacyQueryLog';
export const PME_NAVIGATION_SELECT = 'PmeNavigationSelect';
export const PME_EXPORT_MENU = 'PmeExportMenu';
export const VUE_SELECT = 'VueSelect';
export const PROJECT_ACTIONS_MENU = 'ProjectActionsMenu';
export const PROJECT_PAYMENT_ACTIONS_MENU = 'ProjectPaymentsActionsMenu';
export const SEPA_BULK_TRANSACTION_ACTIONS_MENU = 'SepaBulkTransactionActionsMenu';

export interface ComponentProps {
  [DUAL_LISTBOX]: DualListboxComponentProps;
  [EMAIL_FORM_ENVELOPE]: EmailFormEnvelopeProps;
  [DOKU_WIKI_WRAPPER]: {
    wikiPage?: string;
    query?: Record<string, string>;
    iFrameAttributes?: Record<string, string>;
    fullScreen?: boolean;
    onIframeLoaded?: () => void;
    onIframeResize?: (event: ResizeObserverEntry) => void;
    onUpdateLoading?: (loading: boolean) => void;
    onError?: () => void;
  };
  [DONATION_RECEIPTS_ACTION_MENU]: {
    enableOverviewItem?: boolean;
    entityId: number;
    paymentId: number;
    menuCaption?: string;
    projectId: number;
    projectName: string;
    template: string;
  };
  [INVOICE_ACTIONS_MENU]: {
    amount?: number;
    currencyCode?: string;
    debitorId?: number;
    debitorName?: string;
    enableOverviewItem?: boolean;
    entityId: number;
    invoiceNumber: string;
    menuCaption?: string;
    originatorId: number;
    originatorName?: string;
    projectId: number;
    projectName: string;
    template: string;
  };
  [LEGACY_QUERY_LOG]: {
    queryLog: LegacySqlQueryLogItem[];
  };
  [PME_NAVIGATION_SELECT]: PmeNavigationSelectComponentProps;
  [PME_EXPORT_MENU]: PmeExportMenuComponentProps;
  [VUE_SELECT]: VueSelectComponentProps;
  [PROJECT_ACTIONS_MENU]: {
    entityId: number;
    projectName?: string;
    forceProjectName?: boolean;
    enableOverviewItem?: boolean;
    template: string;
  };
  [PROJECT_PAYMENT_ACTIONS_MENU]: {
    amount?: number;
    entityId: number;
    currencyCode?: string;
    debitorId: number;
    debitorName: string;
    enableOverviewItem?: boolean;
    isDonation: boolean;
    menuCaption?: string;
    projectId: number;
    projectName: string;
    template: string;
  };
  [SEPA_BULK_TRANSACTION_ACTIONS_MENU]: {
    enableOverviewItem?: boolean;
    entityId: number;
    menuCaption?: string;
    projectId: number;
    projectName: string;
    template: string;
  };
}

export type PropsData<C extends keyof ComponentProps> = ComponentProps[C];

export type MountableComponentRequest = {
  [C in keyof ComponentProps]: {
    name: C;
    propsData: PropsData<C>;
  };
}[keyof ComponentProps];
