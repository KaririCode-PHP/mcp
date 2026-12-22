// Asks an independent validator of JSON Schema 2020-12 about every value of
// values.php, and compares. One disagreement fails.
//
//     php values.php 200 200 | node judge.mjs

import { createInterface } from "node:readline";
import Ajv2020 from "ajv/dist/2020.js";

const ajv = new Ajv2020({ strict: true, allowUnionTypes: true, validateFormats: false });
const schemas = [];
const seen = { accepted: 0, refused: 0 };
const disagreements = [];

for await (const text of createInterface({ input: process.stdin })) {
  const line = JSON.parse(text);
  if (line.schema !== undefined) {
    schemas[line.type] = { validate: ajv.compile(JSON.parse(line.schema)), schema: line.schema };
    continue;
  }
  const { validate, schema } = schemas[line.type];
  const accepted = validate(JSON.parse(line.value));
  seen[accepted ? "accepted" : "refused"] += 1;
  if (accepted !== line.accepted) {
    disagreements.push({ ...line, validator: accepted ? "accepts it" : ajv.errorsText(validate.errors), schema });
  }
}

for (const disagreement of disagreements.slice(0, 10)) {
  console.log(`  DISAGREE ${JSON.stringify(disagreement).slice(0, 1500)}`);
}
const total = seen.accepted + seen.refused;
console.log(`${schemas.length} types and ${total} values: the validator accepts ${seen.accepted} and refuses ${seen.refused}. ${disagreements.length} disagreements.`);
// A run that never saw one of the two verdicts often enough compared nothing.
process.exit(disagreements.length === 0 && schemas.length > 0 && Math.min(seen.accepted, seen.refused) > total / 10 ? 0 : 1);
