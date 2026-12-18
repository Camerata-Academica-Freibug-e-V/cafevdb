/*!
 * SPDX-FileCopyrightText: 2024, 2025, 2026 Claus-Justus Heine <himself@claus-justus-heine.de>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare module '*.svg?raw' {
  const content: string;
  export default content;
}

declare module '*.svg' {
  const content: string;
  export default content;
}

declare module '*.vue' {
  import type { ComponentPublicInstance } from 'vue';
  const instance: ComponentPublicInstance;
  export default instance;
}
