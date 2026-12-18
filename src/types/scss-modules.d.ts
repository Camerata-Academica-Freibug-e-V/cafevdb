/*!
 * SPDX-FileCopyrightText: 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// declare module '*.scss';
declare module 'variables.module.scss' {
  import type { CSS_PREFIX_POSTFIX } from '../../build/ts-types/php-modules/PageRenderer/CssClasses.ts';
  import type { AppName } from '../config.ts';

  export const appName: AppName;
  export const appNameTag: `app-${AppName}`;
  export const pageTag: CSS_PREFIX_POSTFIX;
  export const cssPrefix: `${AppName}-`;
  export const disabledCssClass: 'disabled';
  export const expandedCssClass: 'expanded';
  export const hiddenCssClass: 'hidden';
  export const loadingCssClass: 'loading';
  export const reallyHiddenCssClass: 'reallyhidden';
  export const showDisabledCssClass: 'show-disabled';
  export const hideDisabledCssClass: 'hide-dsabled';
}

declare module 'emailform.module.scss' {
  export const displayCssClass: 'display';
  export const dropdownOpenCssClass: 'dropdown-open';
  export const editCssClass: 'edit';
  export const emptySelectionCssClass: 'empty-selection';
  export const noAttachmentsCssClass: 'no-attachments';
  export const notProjectModeCssClass: 'not-project-mode';
  export const onlyProjectModeCssClass: 'only-project-mode';
  export const projectModeCssClass: 'project-mode';
  export const projectModeOffCssClass: 'project-mode-off';
  export const showSelectableCssClass: 'show-selectable';
}

declare module 'tooltips.module.scss' {
  export const tooltipWideCssClass = 'tooltip-wide';
  export const tooltipVeryWideCssClass = 'tooltip-verywide';
  export const tooltipMostWideCssClass = 'tooltip-mostwide';
}

declare module 'config-check.scss';
declare module 'donation-receipts.scss';
declare module 'emailform.scss';
declare module 'invoices.scss';
declare module 'mobile.scss';
declare module 'musicians.scss';
declare module 'oc-fixes.scss';
declare module 'project-participant-fields-display.scss';
declare module 'sepa-bank-accounts.scss';

declare module '*.module.scss';
