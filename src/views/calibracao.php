<?php
// Calibração da IA (regras 2027): a supervisora confere a Qualidade às cegas; a AuditorIA é comparada com a nota do cliente.
$cq = $OKR['calib_qa'];
$ca = $OKR['calib_aud'];
$base = rtrim(conf('italk_url'), '/') . '/app/accounts/' . (int)cfg('account_id') . '/conversations/';
$CL = $GLOBALS['CLASSES_CSAT'];
$minQa = okrNum('okr_calib_qa_min', 90);
$minAud = okrNum('okr_calib_aud_min', 90);
$tol = okrNum('okr_calib_qa_tolerancia', 10);
$volta = '?' . http_build_query($_GET);
?>
<style>
.cal-resumo{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:16px}
.cal-resumo .painel h2{font-family:var(--serif);font-weight:500;font-size:19px;margin:0 0 4px}
.cal-resumo .big-num{font-size:30px;font-weight:600;letter-spacing:-.6px;font-variant-numeric:tabular-nums;margin:8px 0 4px}
.cal-st{display:inline-block;font-size:12px;font-weight:600;padding:3px 10px;border-radius:999px}
.cal-st.ok{background:#e3f4ea;color:#17663d}.cal-st.pend{background:var(--ambar-claro);color:var(--ambar)}
.cal-item{border-top:1px solid var(--linha-2);padding:16px 0;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px 20px;align-items:start}
.cal-item:first-of-type{border-top:0}
.cal-item h3{margin:0 0 4px;font-size:14.5px}
.cal-item p{margin:0;color:var(--tinta-2);font-size:13px}
.cal-form{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.cal-form label{display:block;font-size:12px;font-weight:500;color:var(--tinta-2);margin-bottom:4px}
.cal-form .campo{background-image:none;padding-right:11px}
.cal-form input[type=number]{width:96px}
.cal-form .com{flex:1;min-width:220px}.cal-form .com input{width:100%;max-width:none}
.cal-tab{width:100%;border-collapse:collapse;font-size:13px}
.cal-tab th{text-align:left;font-weight:500;color:var(--tinta-3);padding:0 8px 8px;border-bottom:1px solid var(--linha)}
.cal-tab td{padding:8px;border-bottom:1px solid var(--linha-2);vertical-align:top;font-variant-numeric:tabular-nums}
.cal-tab .dif-ok{color:#17663d;font-weight:600}.cal-tab .dif-fora{color:var(--vermelho-2);font-weight:600}
.matriz td,.matriz th{text-align:center}.matriz th:first-child,.matriz td:first-child{text-align:left}
.matriz td.diag{background:var(--pri-claro);font-weight:600}
@media (max-width:900px){.cal-resumo{grid-template-columns:minmax(0,1fr)}}
</style>

<div class="cal-resumo">
  <div class="painel">
    <h2>Qualidade (IA)</h2>
    <p class="leg">A supervisora dá a própria nota, sem ver a da IA, em pelo menos <?= okrNumTxt(okrNum('okr_calib_qa_pct', 10)) ?>% dos contatos auditados. Concorda quando a diferença na nota do contato é de até <?= okrNumTxt($tol) ?> pontos.</p>
    <div class="big-num"><?= $cq['n'] ? pct($cq['concordancia'], 2) : '—' ?></div>
    <p style="margin:0 0 8px"><?= num($cq['n']) ?> de <?= num($cq['precisa']) ?> conferidas no período · mínimo de <?= okrNumTxt($minQa) ?>% de concordância</p>
    <span class="cal-st <?= $cq['calibrada'] ? 'ok' : 'pend' ?>"><?= $cq['calibrada'] ? 'Calibrada: vale para meta e bônus' : ($cq['n'] < $cq['precisa'] ? ($cq['precisa'] - $cq['n'] === 1 ? 'Falta 1 conferência' : 'Faltam ' . num($cq['precisa'] - $cq['n']) . ' conferências') : 'Sob calibração: revisar o prompt da IA') ?></span>
  </div>
  <div class="painel">
    <h2>AuditorIA</h2>
    <p class="leg">Nos contatos que o cliente avaliou, a IA também lê a conversa, sem ver a pesquisa. Compara <?= conf('okr_calib_aud_modo', 'positivo') === 'exata' ? 'a categoria exata' : 'positivo (Satisfeito ou Muito Satisfeito) com negativo' ?>.</p>
    <div class="big-num"><?= $ca['n'] ? pct($ca['concordancia'], 2) : '—' ?></div>
    <p style="margin:0 0 8px"><?= num($ca['n']) ?> contatos com as duas notas · mínimo de <?= okrNumTxt($minAud) ?>% de concordância</p>
    <span class="cal-st <?= $ca['calibrada'] ? 'ok' : 'pend' ?>"><?= $ca['calibrada'] ? 'Calibrada: vale para meta e bônus' : ($ca['n'] < okrNum('okr_amostra_min', 30) ? 'Amostra pequena para calibrar' : 'Sob calibração: revisar o prompt da IA') ?></span>
  </div>
</div>

<div class="painel" id="conferir" style="margin-bottom:16px">
  <h3 class="cab-painel">Conferir a Qualidade <?= explica('okr_calibracao') ?></h3>
  <p class="leg">Abra a conversa no iTalk, leia só as mensagens do atendente e dê de 0 a 100 em cada dimensão. A nota da IA aparece depois que você salvar.
    Faixas: 90–100 excelente · 75–89 bom · 60–74 regular · 40–59 fraco · 0–39 crítico.</p>
  <?php if ($AMOSTRA_PEND): foreach ($AMOSTRA_PEND as $c): ?>
    <div class="cal-item" id="cal-<?= (int)$c['conversa'] ?>">
      <div><h3><?= h($c['assunto'] ? $c['assunto'] : 'Conversa ' . $c['conversa']) ?></h3>
        <p><?= h($c['atendente'] ? $c['atendente'] : 'Sem atendente') ?> · <?= date('d/m/Y', strtotime($c['dia'])) ?> · conversa <?= (int)$c['conversa'] ?></p></div>
      <a class="btn" href="<?= h($base . (int)$c['conversa']) ?>" target="_blank" rel="noopener">Abrir no iTalk</a>
      <form class="cal-form" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="calibrar">
        <input type="hidden" name="id" value="<?= (int)$c['conversa'] ?>"><input type="hidden" name="volta" value="<?= h($volta) ?>">
        <div><label for="t<?= (int)$c['conversa'] ?>">Técnica</label><input class="campo" id="t<?= (int)$c['conversa'] ?>" type="number" name="tecnica" min="0" max="100" required></div>
        <div><label for="c<?= (int)$c['conversa'] ?>">Cordialidade</label><input class="campo" id="c<?= (int)$c['conversa'] ?>" type="number" name="cordialidade" min="0" max="100" required></div>
        <div><label for="l<?= (int)$c['conversa'] ?>">Clareza</label><input class="campo" id="l<?= (int)$c['conversa'] ?>" type="number" name="clareza" min="0" max="100" required></div>
        <div class="com"><label for="o<?= (int)$c['conversa'] ?>">Observação (opcional)</label><input class="campo" id="o<?= (int)$c['conversa'] ?>" type="text" name="comentario" maxlength="500"></div>
        <button class="btn pri" type="submit">Salvar e ver a nota da IA</button>
      </form>
    </div>
  <?php endforeach; elseif ($cq['precisa'] > 0): ?>
    <div class="vazio">Amostra do período completa. Obrigado!</div>
  <?php else: ?>
    <div class="vazio">Nenhum contato com nota de qualidade da IA no período.</div>
  <?php endif; ?>
</div>

<?php if ($AMOSTRA_FEITAS): ?>
<div class="painel" style="margin-bottom:16px;overflow-x:auto">
  <h3 class="cab-painel">Conferidas no período</h3><p class="leg">Nota do contato = técnica 40% + cordialidade 30% + clareza 30%.</p>
  <table class="cal-tab"><thead><tr><th>Conversa</th><th>Atendente</th><th>Supervisora (T · C · Cl)</th><th>IA (T · C · Cl)</th><th>Nota supervisora</th><th>Nota IA</th><th>Diferença</th><th></th></tr></thead><tbody>
  <?php foreach ($AMOSTRA_FEITAS as $c): $dif = $c['ia_nota'] === null ? null : abs((int)$c['nota'] - (int)$c['ia_nota']); ?>
    <tr><td><a href="<?= h($base . (int)$c['conversa']) ?>" target="_blank" rel="noopener"><?= (int)$c['conversa'] ?></a><br><span style="color:var(--tinta-3)"><?= h($c['assunto']) ?></span></td>
      <td><?= h($c['atendente']) ?></td>
      <td><?= (int)$c['tecnica'] ?> · <?= (int)$c['cordialidade'] ?> · <?= (int)$c['clareza'] ?><?= $c['comentario'] ? '<br><span style="color:var(--tinta-3)">' . h($c['comentario']) . '</span>' : '' ?></td>
      <td><?= $c['q_nota'] === null ? '—' : (int)$c['q_tecnica'] . ' · ' . (int)$c['q_cordialidade'] . ' · ' . (int)$c['q_clareza'] ?></td>
      <td><b><?= (int)$c['nota'] ?></b></td><td><?= $c['ia_nota'] === null ? '—' : (int)$c['ia_nota'] ?></td>
      <td class="<?= $dif === null ? '' : ($dif <= $tol ? 'dif-ok' : 'dif-fora') ?>"><?= $dif === null ? '—' : $dif . ($dif <= $tol ? ' · concorda' : ' · discorda') ?></td>
      <td><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="descalibrar"><input type="hidden" name="id" value="<?= (int)$c['conversa'] ?>"><input type="hidden" name="volta" value="<?= h($volta) ?>"><button class="btn" type="submit">Desfazer</button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>

<div class="grade">
  <div class="painel c5" style="overflow-x:auto">
    <h3 class="cab-painel">Cliente × AuditorIA</h3><p class="leg">Contatos com as duas notas no período. A diagonal é onde concordam.</p>
    <?php if ($MATRIZ): $ks = array('muito_satisfeito', 'satisfeito', 'insatisfeito'); ?>
      <table class="cal-tab matriz"><thead><tr><th>Cliente \ IA</th><?php foreach ($ks as $k): ?><th><?= h($CL[$k]) ?></th><?php endforeach; ?></tr></thead><tbody>
      <?php foreach ($ks as $c): ?><tr><td><?= h($CL[$c]) ?></td><?php foreach ($ks as $i): ?><td class="<?= $c === $i ? 'diag' : '' ?>"><?= num(isset($MATRIZ[$c][$i]) ? $MATRIZ[$c][$i] : 0) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
      </tbody></table>
    <?php else: ?><div class="vazio">Nenhum contato com as duas notas no período.</div><?php endif; ?>
  </div>
  <div class="painel c7" style="overflow-x:auto">
    <h3 class="cab-painel">Onde a IA discordou do cliente</h3><p class="leg">Leia as conversas para ajustar o prompt da AuditorIA quando a concordância ficar abaixo do mínimo.</p>
    <?php if ($DISCORDA): ?>
      <table class="cal-tab"><thead><tr><th>Conversa</th><th>Cliente</th><th>IA</th><th>Por que a IA classificou assim</th></tr></thead><tbody>
      <?php foreach ($DISCORDA as $x): ?>
        <tr><td><a href="<?= h($base . (int)$x['conversa']) ?>" target="_blank" rel="noopener"><?= (int)$x['conversa'] ?></a><br><span style="color:var(--tinta-3)"><?= date('d/m', strtotime($x['dia'])) ?> · <?= h($x['atendente']) ?></span></td>
          <td><?= h(isset($CL[$x['classe_cliente']]) ? $CL[$x['classe_cliente']] : '') ?> (<?= (int)$x['nota_cliente'] ?>)</td>
          <td><?= h(isset($CL[$x['aud_csat']]) ? $CL[$x['aud_csat']] : $x['aud_csat']) ?></td><td><?= h($x['aud_csat_motivo']) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    <?php else: ?><div class="vazio">Nenhuma discordância no período.</div><?php endif; ?>
  </div>
</div>
