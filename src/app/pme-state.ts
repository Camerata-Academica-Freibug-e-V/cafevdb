/*!
 * SPDX-FileCopyrightText: 2011-2016, 2020, 2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * @file
 *
 * General PME table stuff, popup-handling.
 */

import type { PMEInitialState } from '../../build/ts-types/php-modules/Controller/DTO.ts';
import type { EnumTemplate } from '../../build/ts-types/php-modules/PageRenderer.ts';
import type { TemplateRenderer } from './template-renderer.ts';

import { appName, initialState } from './config.ts';
import { globalStateInitializer } from './globalstate-factory.ts';
import globalState from './globalstate.ts';

export type PageTemplateValue = `${EnumTemplate}`;

export type TableDialogOptions<S extends PageTemplateValue = PageTemplateValue> = {
  ambientContainerSelector: string;
  dialogHolderCSSId: string;
  reloadName: string;
  reloadValue: string;
  reloadMode?: 'discard';
  initialViewOperation: boolean;
  initialName: string;
  initialValue: string;
  modified: boolean;
  templateRenderer: TemplateRenderer<S>;
  template: S;
  modalDialog?: boolean;
  projectId?: number;
  projectName?: string;
};

export type RejectTuple = {
  xhr: JQuery.jqXHR;
  status: string;
  errorThrown: string;
};

export type TriggerData = {
  resolve?: (result: 'reloaded'|'cancelled'|'deleted'|'invalid') => void;
  // eslint-disable-next-line @typescript-eslint/no-explicit-any
  reject?: (arg: RejectTuple) => Promise<any>;
  setup?: boolean;
  postOpen?: ($dialogHolder: JQuery) => void;
};

export type TableDialogCallbackData<S extends PageTemplateValue = PageTemplateValue> = {
  reason?: 'dialogOpen'|'dialogClose'|'layoutChange'|'tabChange'|'unknown'|'formSubmit';
  htmlResponse?: string;
  closedBy?: string;
  triggerData?: TriggerData;
  tableDialogOptions?: TableDialogOptions<S>;
};

export interface PHPMyEditState extends PMEInitialState {
  directChange: boolean;
  filterSelectPlaceholder: string;
  filterSelectNoResult: string;
  selectChosen: boolean;
  filterSelectChosenTitle: string;
  inputSelectPlaceholder: string;
  inputSelectNoResult: string;
  inputSelectChosenTitle: string;
  pmePrefix: string;
  singleDeselectOffset: number;
  defaultSelector: string;

  /* actual volatile state variables */
  openDialogs: Record<string, boolean>;

  stopped: boolean;

  pageRowsDefault: number;
  deselectInvisibleMiscRecs: boolean;
  showDisabled: boolean;
  initialFilterVisibility: boolean;

  initialized?: boolean;

  emit: boolean;

  restoreHistory?: boolean;
}

const PHPMyEditDefault = {
  directChange: false,
  filterSelectPlaceholder: 'Select a filter Option',
  filterSelectNoResult: 'No values match',
  selectChosen: true,
  filterSelectChosenTitle: 'Select from the pull-down menu. Double-click will submit the form.',
  inputSelectPlaceholder: 'Select an option',
  inputSelectNoResult: 'No values match',
  inputSelectChosenTitle: 'Select from the pull-down menu.',
  pmePrefix: 'pme',
  singleDeselectOffset: 18,
  defaultSelector: `#${appName}-page-body`, // for delegate handlers, survives pseudo-submit

  /* actual volatile state variables */
  tableLoadCallbacks: {},
  openDialogs: {},

  stopped: false,
};

/****************************************************************************
 *
 * Mix-in PHP setup parameters.
 *
 */

globalStateInitializer((globalState) => {
  Object.assign(
    globalState.PHPMyEdit,
    {
      ...PHPMyEditDefault,
      ...initialState.PHPMyEdit,
      ...globalState.PHPMyEdit, // safe-guard against accidental multiple execution
      initialized: true,
    },
  );
});

const PHPMyEdit = new Proxy(globalState.PHPMyEdit, {
  get(_target, property) {
    return Reflect.get(globalState.PHPMyEdit, property);
  },
  set(_target, property, value) {
    return Reflect.set(globalState.PHPMyEdit, property, value);
  },
});

const pmeDialogCSSId = PHPMyEdit.pmePrefix + '-table-dialog';
const pmeDefaultSelector = PHPMyEdit.defaultSelector;
const pmePrefix = PHPMyEdit.pmePrefix;
const PMEPrefix = pmePrefix.toUpperCase();
const pmeOpenDialogs = PHPMyEdit.openDialogs;

export {
  pmeDefaultSelector as defaultSelector,
  pmeDialogCSSId as dialogCSSId,
  pmeOpenDialogs as openDialogs,
  PHPMyEdit,
  pmePrefix as prefix,
  PMEPrefix as ucPrefix,
};
