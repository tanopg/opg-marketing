// chuyển đặc tả OpenAPI (YAML) của dịch vụ marketing sang JSON cho PHP đọc — `node scripts/marketing-spec.mjs <vào.yaml> <ra.json>`
// (Symfony YAML không đọc được flow mapping dài của file này; js-yaml MIT đọc được).
import fs from 'node:fs';
import yaml from 'js-yaml';

const [, , input, output] = process.argv;
const doc = yaml.load(fs.readFileSync(input, 'utf8'));
if (!doc || typeof doc.paths !== 'object') {
    console.error('Không phải đặc tả OpenAPI (thiếu paths)');
    process.exit(1);
}
fs.writeFileSync(output, JSON.stringify({ info: doc.info ?? {}, paths: doc.paths, components: doc.components ?? {} }));
console.log(Object.keys(doc.paths).length + ' paths');
