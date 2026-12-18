/*!
 * SPDX-FileCopyrightText: 2021, 2022, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * @file
 *
 * Collect some jQuery tweaks in this file.
 */

import $ from './jquery.ts';

import 'jquery-ui/ui/widgets/progressbar';

type Progressbar = JQueryUI.Progressbar & JQueryUI.WidgetCommonProperties;

$.widget('ui.progressbar', $.ui.progressbar, {
  _create(this: Progressbar) {
    console.debug('OVERRIDE PROGRESSBAR');
    this._super();
  },
  _refreshValue(this: Progressbar) {
    this._super();
    const percentage = this._percentage();
    this.valueDiv.width(percentage.toFixed(6) + '%');
  },
});
