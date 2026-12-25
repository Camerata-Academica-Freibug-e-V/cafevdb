/**
 * Minimal JSDoc plugin: strip TypeScript syntax with Babel before JSDoc
 * parses the source. Replaces the unmaintained jsdoc-babel; JSDoc itself
 * parses modern JavaScript, only the type annotations need to go.
 */
import * as babel from '@babel/core';

export const handlers = {
  beforeParse(event) {
    if (!/\.(ts|tsx)$/.test(event.filename)) {
      return;
    }
    const result = babel.transformSync(event.source, {
      filename: event.filename,
      babelrc: false,
      configFile: false,
      comments: true,
      retainLines: true,
      presets: ['@babel/preset-typescript'],
    });
    event.source = result.code;
  },
};
