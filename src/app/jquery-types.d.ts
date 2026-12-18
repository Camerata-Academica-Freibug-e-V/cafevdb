/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// import type { RawEditorOptions as MCEEditorOptions, Editor as MCEEditor } from 'tinymce';
// import { type RawEditorOptions, type Editor } from 'tinymce';

type TooltipOptions = Tooltip.Options & {
  cssclass: string[];
  timestamp?: number;
};

type TooltipMethods =
  'show'
  | 'hide'
  | 'toggle'
  | 'enable'
  | 'disable'
  | 'toggleEnabled'
  | 'update'
  | 'setContent'
  | 'dispose';

interface LockUnlockOptions {
  position: 'bottom'|'middle'|'top';
  locked: boolean;
  hardLocked: boolean;
  cssClass?: string;
}
type LockUnlockCommands = 'disable'|'enable'|'lock'|'hardlock'|'destroy'|'checkbox'|'label'|'options';

type HTMLFormElement = HTMLButtonElement
  | HTMLFieldSetElement
  | HTMLInputElement
  | HTMLObjectElement
  | HTMLOutputElement
  | HTMLSelectElement
  | HTMLTextAreaElement;

interface JQuery<TElement = HTMLElement> {
  cafevDialog: JQuery<TElement>['dialog'];
  cafevTooltip: {
    (config?: |Partial<TooltipOptions>|TooltipMethods): JQuery<TElement>;
    enable: () => void;
    disable: () => void;
    remove: () => void;
    hide: () => void;
  };
  tooltip: Tooltip.jQueryInterface;
  hasVerticalScrollbar: () => boolean;
  elements: () => [number, TElement][];
  fileupload(options: Record<string, unknown>|'option'|'destroy', option?: string, value?: unknown): JQuery<TElement>;
  iFrameResize(options: iframeResizer.IFrameOptions): JQuery<TElement>;
  datetimepicker(argument: 'destroy'|Record<string, unknown>, ...rest: unknown): JQuery<TElement>;
  readonly(state?: boolean|string): JQuery<TElement>;
  lockUnlock(argument?: LockUnlockCommands|Partial<LockUnlockOptions>, value?: null|undefined|boolean|string): JQuery<TElement>;
  octemplate<T extends Record<string, unknown>>(vars: T, options?: { escapeFunction?: (x: string) => string }): JQuery<HTMLElement>;
  avatar(user: string, size: number): void;
}

interface JQueryStatic {
  datetimepicker: {
    setLocale(locale: string): void;
  };
}

interface JQuery<TElement = HTMLElement> {
  chosen(options?: Chosen.Options|'destroy'): JQuery<TElement>;
}

declare namespace Chosen {
  /** Options accepted by the Vue compatibility facade, not the retired widget. */
  interface Options {
    width?: string;
    inherit_select_classes?: boolean;
    disable_search?: boolean;
    disable_search_threshold?: number;
    allow_single_deselect?: boolean;
    no_results_text?: string;
    single_backstroke_delete?: boolean;
    title_attributes?: string[];
    dropup?: boolean|'auto';
  }
}

declare namespace JQueryUI {
  interface ButtonOptions {
    icons?: never;
    text?: string; // just the "text" attribute of the button element
    html?: string; // just the "html" attribute of the button element
    icon?: string;
    iconPosition?: 'beginning'|'end'|'top'|'bottom';
    showLabel?: boolean; // ... but will just do nothin
    showText?: boolean; // ... from the docu, but is also an no-op
    label?: string;
    click?: (event?: JQuery.TriggeredEvent) => void;
    // aditional HTML attributes
    [key: string]: string|unknown;
  }
  interface WidgetCommonProperties {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    _super(...args: unknown[]): any;
  }
  interface Progressbar {
    _percentage(): number;
    valueDiv: JQuery<HTMLDivElement>;
  }
}
