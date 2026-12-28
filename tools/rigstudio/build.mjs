import { build } from 'esbuild';
import fs from 'fs';
const r = await build({ entryPoints: ['src/app.js'], bundle: true, format: 'iife', minify: true, write: false, target: ['chrome80'], legalComments: 'none' });
let js = r.outputFiles[0].text.replace(/<\/script/gi, '<\\/script');
const lic = '/* Rig Studio for FFTEdit Store. Uses three.js (MIT License, Copyright 2010-2024 three.js authors) */\n';
const html = fs.readFileSync('src/shell.html', 'utf8').replace('<script>/*BUNDLE*/</script>', () => '<script>' + lic + js + '</script>');
fs.mkdirSync('dist', { recursive: true }); fs.writeFileSync('dist/index.html', html);
console.log('dist/index.html', (html.length / 1024).toFixed(0), 'KB');
