/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// silly support function for stripping template: from a string

import { DataConstants } from '../../build/ts-types/php-modules/PageRenderer.ts';

const RENDERER_PREFIX = DataConstants.RENDERER_PREFIX_TAG;
export type RendererPrefixType = typeof DataConstants.RENDERER_PREFIX_TAG;
export type TemplateRenderer<S extends string, T extends RendererPrefixType = RendererPrefixType> = `${T}${S}`;

export const templateRenderer = <S extends string>(template: S): TemplateRenderer<S> => `${RENDERER_PREFIX}${template}`;

export const templateFromRenderer = <S extends string>(templateRenderer: TemplateRenderer<S>): S => templateRenderer.replace(RENDERER_PREFIX, '') as S;
