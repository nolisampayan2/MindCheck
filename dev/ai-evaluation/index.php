<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/config.php';
require __DIR__.'/lib.php';
enforceDevelopmentIsolation();
$originalCases = require __DIR__.'/cases.php';
$blindCases = require __DIR__.'/blind_cases.php';
$cases = [];
foreach ($originalCases as $case) { $case['set'] = 'original'; $cases[] = $case; }
foreach ($blindCases as $case) { $case['set'] = 'blind'; $cases[] = $case; }
$configured = trim((string)mindcheckConfigValue('MINDCHECK_GROQ_API_KEY')) !== '';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MindCheck AI Evaluation</title><link rel="stylesheet" href="style.css"></head>
<body><main><header><p class="eyebrow">DEVELOPMENT ONLY · ISOLATED HARNESS</p><h1>MindCheck AI Evaluation</h1><p>Groq · <?=htmlspecialchars(GROQ_MODEL)?> · strict JSON Schema</p></header>
<?php if(!$configured):?><div class="notice">Groq is not configured. Set <code>MINDCHECK_GROQ_API_KEY</code> in the local Apache environment, then restart Apache. Never paste the key into this page or chat.</div><?php endif;?>
<section class="controls"><label>Predefined case<select id="case"><option value="">Manual synthetic entry</option><optgroup label="Original evaluation set"><?php foreach($cases as $c):?><?php if($c['set']==='original'):?><option value="<?=htmlspecialchars($c['id'])?>"><?=htmlspecialchars($c['id'].' — '.$c['emotion'].' / '.$c['language'])?></option><?php endif;?><?php endforeach;?></optgroup><optgroup label="Blind validation set"><?php foreach($cases as $c):?><?php if($c['set']==='blind'):?><option value="<?=htmlspecialchars($c['id'])?>"><?=htmlspecialchars($c['id'].' — '.$c['emotion'].' / '.$c['language'])?></option><?php endif;?><?php endforeach;?></optgroup></select></label>
<label>Synthetic journal<textarea id="journal" maxlength="5000" rows="7" placeholder="Type synthetic text only—never real journal or personal data."></textarea></label>
<div class="meta"><span>Set: <b id="set">Manual</b></span><span>Expected: <b id="expected">N/A</b></span><span>Language: <b id="language">Manual</b></span><span>Tags: <b id="tags">—</b></span></div>
<div class="actions"><button id="analyze" <?=$configured?'':'disabled'?>>Analyze</button><button id="all" class="secondary" <?=$configured?'':'disabled'?>>Run original 24</button><button id="blind-all" class="secondary" <?=$configured?'':'disabled'?>>Run blind validation 24</button><span id="progress"></span></div></section>
<section class="result"><h2>Latest result</h2><div class="grid"><article><small>AI emotion</small><strong id="emotion">—</strong></article><article><small>Expected vs AI</small><strong id="match">—</strong></article><article><small>Latency</small><strong id="latency">—</strong></article><article><small>Validation</small><strong id="validation">—</strong></article></div><h3>Summary</h3><p id="summary">—</p><h3>Reflection</h3><p id="reflection">—</p><p id="error" role="alert"></p></section>
<section><h2>Batch summary</h2><div id="batch-name"></div><div id="batch-summary" class="stats">No batch run yet.</div><div id="group-stats"></div><h2>Batch results</h2><table><thead><tr><th>Case</th><th>Expected</th><th>AI</th><th>Result</th><th>Validation/error</th><th>ms</th></tr></thead><tbody id="batch"><tr><td colspan="6">No batch run yet.</td></tr></tbody></table></section></main>
<script>const cases=<?=json_encode($cases,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;</script><script src="app.js"></script></body></html>
