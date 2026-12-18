/*!
 * SPDX-FileCopyrightText: 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type ErrorContext = Record<PropertyKey, PropertyKey|string|number|object|undefined|null|boolean>;

export class AppError<C extends ErrorContext = ErrorContext> extends Error {

  constructor(context: C, ...p: ConstructorParameters<ErrorConstructor>) {
    super(...p);
    this.context = context;
    this.name = 'AppError';
  }

  context: ErrorContext;

}

export type ErrorHandler = <C extends ErrorContext = ErrorContext, E extends AppError<C> = AppError<C>>(error: E) => void;
