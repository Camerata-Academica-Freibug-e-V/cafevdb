/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { EnumFileUploadMode } from '../../../build/ts-types/php-modules/Controller.ts';

export type TemplateFileUploadMode = Exclude<EnumFileUploadMode, EnumFileUploadMode.TEST>;

export type TemplateParameters = {
  cloudFileSystemOperations: {
    files: string;
    operations: string;
    widgetCssClass: string;
    widgetRadioName: string;
  } & {
    [ḳ in `${TemplateFileUploadMode}CssClass`]?: string;
  } & {
    [ḳ in `${TemplateFileUploadMode}Selected`]?: ''|'checked';
  } & {
    [ḳ in `${TemplateFileUploadMode}Disabled`]?: ''|'disabled';
  };
  fileUploadTemplate: {
    wrapperId: string;
    formClass: string;
    accept: string;
    uploadName: string;
    requestToken: string;
    uploadData?: string;
    projectId?: number;
    musicianId?: number;
  };
  imageFileUploadTemplate: {
    formId: string;
    ownerId: number;
    imageId: number;
    joinTable: string;
    requestToken: string;
    imageSize: number;
  };
  musicianAddressViewTemplate: {
    id: number;
    personalPublicName: string;
    email?: null|string;
    fixedLinePhone?: null|string;
    mobilePhone?: null|string;
    addressSupplement?: null|string;
    streetAndNumber: string;
    postalCode?: null|string;
    country?: null|string;
    duplicatesProbability: number;
    reasons: string;
  };
  progressWrapperTemplate: {
    wrapperId: string;
    caption: string;
    label: string;
  };
};
