import { readFileSync } from 'node:fs';
import StyleDictionary from 'style-dictionary';

StyleDictionary.registerTransform({
  name: 'duration/css',
  type: 'value',
  filter: (token, options) => (options.usesDtcg ? token.$type : token.type) === 'duration',
  transform: (token, _, options) => {
    const val = options.usesDtcg ? token.$value : token.value;

    if (typeof val !== 'object' || val === null || Array.isArray(val)) {
      return val;
    }

    return `${val.value}${val.unit}`;
  },
});

const pipelines = JSON.parse(
  readFileSync(new URL('./style-dictionary.config.json', import.meta.url), 'utf8'),
);

await Promise.all(
  pipelines.map(async (config) => {
    const sd = new StyleDictionary(config);
    await sd.buildAllPlatforms();
  }),
);
