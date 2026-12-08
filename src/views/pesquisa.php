<?php
// Tela "Pesquisa": respostas da pesquisa de satisfação no WhatsApp (botões), com os filtros do painel.
if (!$PQ_OK): ?>
  <div class="painel"><div class="vazio">Esta tela precisa da atualização do banco<?= $ADMIN ? ': vá em <a href="?p=config#banco">Configurações &gt; Atualização do banco</a>.' : '. Peça a um administrador.' ?></div></div>
<?php return; endif;

$taxaResp  = taxa($kp['respondidas'], $kp['enviadas']);
$taxaRespA = taxa($kpa['respondidas'], $kpa['enviadas']);
$satP      = taxa($kp['satisfeitos'], $kp['respondidas']);
$satPA     = taxa($kpa['satisfeitos'], $kpa['respondidas']);
$corNota = function ($r) {
    $r = (int)$r;
    return $r >= 5 ? 'var(--pri)' : ($r === 4 ? '#86c4da' : ($r === 3 ? '#9aa5b6' : ($r === 2 ? '#e07b74' : 'var(--vermelho)')));
};
$ehSistema = function ($titulo) use ($MOT_CFG, $MOT_SIS) {
    foreach ($MOT_CFG as $m) {
        if ($m['titulo'] === $titulo && $m['sistema']) {
            return true;
        }
    }
    return in_array($titulo, $MOT_SIS, true);       // marcado como sistema quando foi respondido
};
$linkItalk = function ($conv) {
    return rtrim(conf('italk_url'), '/') . '/app/accounts/' . contaPesquisa() . '/conversations/' . (int)$conv;
};
$totResp = max(1, (int)$kp['respondidas']);
?>
<style>
/* faixa de indicadores e listas curtas (mesmo visual do Diagnóstico) */
.faixa{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));background:var(--cartao);border:1px solid var(--linha);border-radius:12px;margin-bottom:16px}
.ind{padding:16px 18px 14px;border-left:1px solid var(--linha);min-width:0;position:relative}
.ind:first-child{border-left:0}
.ind .rot{color:var(--tinta-2);font-size:12.5px;display:flex;gap:6px;align-items:center}
.ind .val{font-size:26px;font-weight:600;letter-spacing:-.6px;margin:4px 0 6px;font-variant-numeric:tabular-nums;white-space:nowrap}
.ind .val small{font-size:14px;color:var(--tinta-3);font-weight:500;letter-spacing:0}
.ind .baixo{display:flex;align-items:baseline;flex-wrap:wrap;gap:4px 10px;min-height:20px}
.ind.alerta .val{color:var(--vermelho-2)}
.ind a.fila{font-size:12.5px;color:var(--vermelho-2);font-weight:500;text-decoration:none}
.ind a.fila:hover{text-decoration:underline}
.delta{font-size:12px;font-weight:500;white-space:nowrap}
.delta.bom{color:#0a6b3c}.delta.ruim{color:var(--vermelho-2)}.delta.neutro{color:var(--tinta-3)}
.ajuda{display:inline-grid;place-items:center;width:15px;height:15px;border-radius:50%;border:1px solid #c6cfdc;color:var(--tinta-3);font-size:10px;font-weight:600;cursor:help}
@media (max-width:1280px){.faixa{grid-template-columns:repeat(3,minmax(0,1fr))}.ind:nth-child(4){border-left:0}.ind:nth-child(n+4){border-top:1px solid var(--linha)}}
@media (max-width:620px){.faixa{grid-template-columns:repeat(2,minmax(0,1fr))}.ind{border-left:0;border-top:1px solid var(--linha)}.ind:nth-child(-n+2){border-top:0}.ind:nth-child(even){border-left:1px solid var(--linha)}}
.big-num{font-size:34px;font-weight:600;letter-spacing:-.8px;font-variant-numeric:tabular-nums;margin:4px 0 2px}
.baixo-num{display:flex;gap:10px;flex-wrap:wrap;align-items:baseline;margin-bottom:14px}
.mini-linhas{display:flex;flex-direction:column;gap:8px;border-top:1px solid var(--linha-2);padding-top:12px}
.mini-linhas div{display:flex;justify-content:space-between;gap:12px;font-size:13px;color:var(--tinta-2)}
.mini-linhas b{color:var(--tinta);font-variant-numeric:tabular-nums}
.pq-serie{display:flex;align-items:flex-end;gap:4px;height:150px;padding-top:8px}
.pq-serie .col{flex:1;min-width:6px;display:flex;flex-direction:column;justify-content:flex-end;align-items:stretch;height:100%;position:relative}
.pq-serie .col i{display:block;background:var(--linha-2);border-radius:3px 3px 0 0}
.pq-serie .col i.r{background:var(--pri);position:absolute;bottom:0;left:0;right:0}
.pq-serie .col:hover i{filter:brightness(.92)}
.pq-eixo{display:flex;justify-content:space-between;color:var(--tinta-3);font-size:11.5px;margin-top:6px}
.pq-leg{display:flex;gap:14px;color:var(--tinta-3);font-size:12px;margin-top:8px}
.pq-leg i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:5px;vertical-align:-1px}
table.pq{width:100%;border-collapse:collapse;font-size:13.5px}
table.pq th{text-align:left;font-weight:500;color:var(--tinta-3);font-size:12.5px;padding:0 10px 10px;border-bottom:1px solid var(--linha);white-space:nowrap}
table.pq td{padding:10px;border-bottom:1px solid var(--linha-2);vertical-align:top}
table.pq td.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
table.pq tr:last-child td{border-bottom:0}
.resp{display:flex;gap:14px;padding:14px 0;border-top:1px solid var(--linha-2)}
.resp:first-of-type{border-top:0;padding-top:4px}
.resp .c{font-family:var(--serif);font-size:15px;line-height:1.45;margin:0 0 7px;white-space:pre-line}
.resp .c.sem{font-family:inherit;color:var(--tinta-3);font-size:13px}
.resp .meta{display:flex;flex-wrap:wrap;gap:6px;align-items:center;color:var(--tinta-3);font-size:12.5px}
.resp .meta a{margin-left:auto;font-weight:500;text-decoration:none}
.resp .meta a:hover{text-decoration:underline}
.abas{display:flex;gap:6px;flex-wrap:wrap;margin:-4px 0 12px}
.abas a{padding:5px 12px;border-radius:999px;border:1px solid var(--linha);text-decoration:none;color:var(--tinta-2);font-size:13px}
.abas a.ativa{background:var(--pri-claro);border-color:var(--pri-foco);color:var(--pri-2);font-weight:500}
.tag.sis{background:var(--ambar-claro);color:var(--ambar)}
</style>

<?php if (contaPesquisa() !== (int)cfg('account_id')): ?>
  <div class="painel" style="background:var(--ambar-claro);border-color:#f0d9a8;margin-bottom:16px;padding:14px 18px">
    <b>Modo teste:</b> mostrando a pesquisa da conta <?= contaPesquisa() ?> do iTalk, configurada em
    <?= $ADMIN ? '<a href="?p=config#csat_wa">Configurações &gt; Pesquisa no WhatsApp</a>' : 'Configurações' ?>.
    Esses dados <b>não</b> entram no CSAT, no ranking de Atendentes nem na Auditoria CSAT. Os filtros de atendente e time valem só para a conta <?= (int)cfg('account_id') ?>.
  </div>
<?php endif; ?>
<?php if ((int)$kp['enviadas'] === 0 && (int)$kp['erros'] === 0): ?>
  <div class="painel"><div class="vazio">Nenhuma pesquisa enviada no período<?= confLigado('csat_wa_ativo') ? '.' : '. A pesquisa no WhatsApp está desligada' . ($ADMIN ? ' (<a href="?p=config#csat_wa">Configurações</a>).' : '.') ?></div></div>
<?php return; endif; ?>

<section class="faixa" aria-label="Indicadores da pesquisa">
  <div class="ind">
    <div class="rot">Pesquisas enviadas</div>
    <div class="val"><?= num($kp['enviadas']) ?></div>
    <div class="baixo"><?= delta($kp['enviadas'], $kpa['enviadas'], 'rel', true) ?></div>
  </div>
  <div class="ind" data-tour="1" data-tour-titulo="Taxa de resposta" data-tour-texto="Quantos clientes responderam a pesquisa. É o número que mostra se os botões funcionam melhor que o link.">
    <div class="rot">Taxa de resposta <?= explica('pq_taxa') ?></div>
    <div class="val"><?= pct($taxaResp) ?></div>
    <div class="baixo"><span class="delta neutro"><?= num($kp['respondidas']) ?> respostas</span><?= delta($taxaResp, $taxaRespA, 'pp', true) ?></div>
  </div>
  <div class="ind">
    <div class="rot">Clientes satisfeitos <?= explica('pq_satisf') ?></div>
    <div class="val"><?= pct($satP) ?></div>
    <div class="baixo"><?= metaHtml((int)$kp['respondidas'] ? $satP : null, 85, true, '85%') ?><?= delta($satP, $satPA, 'pp', true) ?></div>
  </div>
  <div class="ind">
    <div class="rot">Nota média</div>
    <div class="val"><?= $kp['media'] !== null ? num($kp['media'], 2) : '—' ?><small> de 5</small></div>
    <div class="baixo"><?= delta($kp['media'], $kpa['media'], 'abs', true) ?></div>
  </div>
  <div class="ind <?= (int)$kp['baixas'] > 0 ? 'alerta' : '' ?>">
    <div class="rot">Notas baixas</div>
    <div class="val"><?= num($kp['baixas']) ?></div>
    <div class="baixo"><?php if ((int)$kp['sistema']): ?><span class="delta neutro"><?= num($kp['sistema']) ?> do sistema</span><?php endif; ?>
      <?php if ((int)$kp['baixas']): ?><a class="fila" href="<?= h(url(array('p' => 'fila'))) ?>">Ver na auditoria</a><?php endif; ?></div>
  </div>
  <div class="ind">
    <div class="rot">Comentários</div>
    <div class="val"><?= num($kp['comentarios']) ?></div>
    <div class="baixo"><span class="delta neutro" title="Notas que o cliente escreveu em vez de clicar"><?= (int)$kp['escritas'] === 1 ? '1 nota escrita' : num($kp['escritas']) . ' notas escritas' ?></span></div>
  </div>
</section>

<div class="grade">
  <div class="painel c5" data-tour="2" data-tour-titulo="Como os clientes avaliaram" data-tour-texto="Quantas respostas cada opção recebeu. As notas escritas pelo cliente (em vez de clicar) entram junto.">
    <h3 class="cab-painel">Como avaliaram o atendimento</h3><p class="leg"><?= num($kp['respondidas']) ?> respostas no período</p>
    <?php if ($distP): ?>
      <div class="hbar">
        <?php foreach ($distP as $d): ?>
          <div class="t" title="Nota <?= (int)$d['rating'] ?> de 5"><?= h($d['titulo']) ?></div>
          <div class="b"><i style="width:<?= round(100 * $d['n'] / $totResp, 1) ?>%;background:<?= $corNota($d['rating']) ?>"></i></div>
          <div class="n" title="<?= (int)$d['escritas'] ?> escritas"><?= num($d['n']) ?></div>
        <?php endforeach; ?>
      </div>
      <p class="leg" style="margin-top:12px"><?php foreach ($distP as $i => $d) { echo ($i ? ' · ' : '') . h($d['titulo']) . ' ' . pct(taxa($d['n'], $totResp), 0); } ?></p>
    <?php else: ?><div class="vazio">Nenhuma resposta ainda.</div><?php endif; ?>
  </div>

  <div class="painel c7" data-tour="3" data-tour-titulo="O que o cliente apontou" data-tour-texto="Os motivos escolhidos pelo próprio cliente quando deu nota baixa. Os de sistema não contam na nota do atendente.">
    <h3 class="cab-painel">O que o cliente apontou no atendimento <?= explica('pq_motivos') ?></h3><p class="leg">Motivos escolhidos nas notas baixas</p>
    <?php if ($motP): $mx = (int)$motP[0]['n']; ?>
      <div class="hbar">
        <?php foreach ($motP as $m): $sis = $ehSistema($m['motivo']); ?>
          <div class="t"><?= h($m['motivo']) ?><?= $sis ? ' <span class="tag sis">sistema</span>' : '' ?></div>
          <div class="b"><i style="width:<?= round(100 * $m['n'] / $mx, 1) ?>%;background:<?= $sis ? 'var(--ambar)' : 'var(--vermelho)' ?>"></i></div>
          <div class="n"><?= num($m['n']) ?></div>
        <?php endforeach; ?>
      </div>
    <?php else: ?><div class="vazio">Nenhum motivo informado no período.</div><?php endif; ?>
  </div>

  <?php if ((int)$kp['respondidas2'] > 0 || csatWaP2Ativa()): $sat2 = taxa($kp['satisfeitos2'], $kp['respondidas2']); $tot2 = max(1, (int)$kp['respondidas2']); ?>
  <div class="painel c4" data-tour="6" data-tour-titulo="Sistema e solução" data-tour-texto="A 2ª pergunta da pesquisa avalia o sistema e a solução do problema. Não entra na nota do atendente.">
    <h3 class="cab-painel">Sistema e solução <?= explica('pq_sistema') ?></h3><p class="leg">2ª pergunta · não conta para o atendente</p>
    <div class="big-num"><?= $kp['media2'] !== null ? num($kp['media2'], 2) : '—' ?><small style="font-size:15px;color:var(--tinta-3);font-weight:500"> de 5</small></div>
    <div class="baixo-num"><span class="delta neutro"><?= num($kp['respondidas2']) ?> respostas</span></div>
    <div class="mini-linhas">
      <div><span>Satisfeitos (4 ou 5)</span><b><?= pct($sat2, 0) ?></b></div>
      <div><span>Notas 1 a 3</span><b><?= num($kp['baixas2']) ?></b></div>
      <div><span>Comentários sobre o sistema</span><b><?= num($kp['comentarios2']) ?></b></div>
    </div>
  </div>
  <div class="painel c4">
    <h3 class="cab-painel">Como avaliaram o sistema</h3><p class="leg">Notas da 2ª pergunta</p>
    <?php if ($distP2): ?>
      <div class="hbar">
        <?php foreach ($distP2 as $d): ?>
          <div class="t"><?= h($d['titulo']) ?></div>
          <div class="b"><i style="width:<?= round(100 * $d['n'] / $tot2, 1) ?>%;background:<?= $corNota($d['rating']) ?>"></i></div>
          <div class="n"><?= num($d['n']) ?></div>
        <?php endforeach; ?>
      </div>
    <?php else: ?><div class="vazio">Nenhuma resposta ainda.</div><?php endif; ?>
  </div>
  <div class="painel c4">
    <h3 class="cab-painel">O que travou no sistema</h3><p class="leg">Motivos nas notas de 1 a 3</p>
    <?php if ($motP2): $mx2 = (int)$motP2[0]['n']; ?>
      <div class="hbar">
        <?php foreach ($motP2 as $m): ?>
          <div class="t"><?= h($m['motivo']) ?></div>
          <div class="b"><i style="width:<?= round(100 * $m['n'] / $mx2, 1) ?>%;background:var(--ambar)"></i></div>
          <div class="n"><?= num($m['n']) ?></div>
        <?php endforeach; ?>
      </div>
      <p style="margin:12px 0 0"><a href="<?= h(url(array('so' => 'sistema'))) ?>#respostas">Ver as respostas</a></p>
    <?php else: ?><div class="vazio">Nenhum motivo informado.</div><?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="painel c8">
    <h3 class="cab-painel">Respostas por <?= $F['grao'] === 'dia' ? 'dia' : 'semana' ?></h3><p class="leg">Enviadas e respondidas</p>
    <?php if ($sp): $mxS = 1; foreach ($sp as $r) { $mxS = max($mxS, (int)$r['enviadas']); } ?>
      <div class="pq-serie" role="img" aria-label="Pesquisas enviadas e respondidas por <?= $F['grao'] ?>">
        <?php foreach ($sp as $r): ?>
          <div class="col" title="<?= h(rotuloBucket($r['b'], $F['grao'])) ?>: <?= (int)$r['respondidas'] ?> de <?= (int)$r['enviadas'] ?> responderam<?= $r['pct_satisfeitos'] !== null ? ', ' . str_replace('.', ',', $r['pct_satisfeitos']) . '% satisfeitos' : '' ?>">
            <i style="height:<?= round(100 * $r['enviadas'] / $mxS, 1) ?>%"></i>
            <i class="r" style="height:<?= round(100 * $r['respondidas'] / $mxS, 1) ?>%"></i>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="pq-eixo"><span><?= h(rotuloBucket($sp[0]['b'], $F['grao'])) ?></span><span><?= h(rotuloBucket($sp[count($sp) - 1]['b'], $F['grao'])) ?></span></div>
      <div class="pq-leg"><span><i style="background:var(--linha-2)"></i>Enviadas</span><span><i style="background:var(--pri)"></i>Respondidas</span></div>
    <?php else: ?><div class="vazio">Sem dados no período.</div><?php endif; ?>
  </div>

  <div class="painel c4">
    <h3 class="cab-painel">O que aconteceu com as pesquisas <?= explica('pq_funil') ?></h3><p class="leg"><?= num($kp['enviadas']) ?> enviadas</p>
    <div class="mini-linhas">
      <div><span>Responderam</span><b><?= num($kp['respondidas']) ?> · <?= pct($taxaResp, 0) ?></b></div>
      <?php if ((int)$kp['pelo_lembrete']): ?><div><span>… depois do lembrete</span><b><?= num($kp['pelo_lembrete']) ?></b></div><?php endif; ?>
      <div><span>Sem resposta</span><b><?= num($kp['sem_resposta']) ?></b></div>
      <div><span>Mudaram de assunto</span><b><?= num($kp['interrompidas']) ?></b></div>
      <div><span>Em andamento</span><b><?= num($kp['em_andamento']) ?></b></div>
      <?php if ((int)$kp['erros']): ?><div><span style="color:var(--vermelho-2)">Erro no envio</span><b><?= num($kp['erros']) ?></b></div><?php endif; ?>
    </div>
  </div>

  <div class="painel c12" data-tour="4" data-tour-titulo="Pesquisa por atendente" data-tour-texto="Resultado de cada pessoa. Notas baixas por problema do sistema aparecem separadas e não pesam para o atendente.">
    <h3 class="cab-painel">Por atendente <?= explica('pq_atendentes') ?></h3><p class="leg">Notas baixas sem contar problema do sistema</p>
    <?php if ($atP): ?>
    <div style="overflow-x:auto">
    <table class="pq">
      <thead><tr><th>Atendente</th><th class="n">Enviadas</th><th class="n">Respondidas</th><th class="n">Taxa de resposta</th><th class="n">Satisfeitos</th><th class="n">Nota média</th><th class="n">Notas baixas</th><th class="n">Motivo sistema</th><th>Motivo mais citado</th><th class="n" title="Média da 2ª pergunta nos atendimentos dessa pessoa. Não entra na nota dela.">Nota do sistema</th></tr></thead>
      <tbody>
      <?php foreach ($atP as $a): ?>
        <tr>
          <td><?php if ($a['id']): ?><a href="<?= h(url(array('atendente' => (int)$a['id']))) ?>" title="Filtrar por este atendente"><?= h($a['atendente']) ?></a><?php else: echo h($a['atendente']); endif; ?></td>
          <td class="n"><?= num($a['enviadas']) ?></td><td class="n"><?= num($a['respondidas']) ?></td>
          <td class="n"><?= $a['taxa'] !== null ? pct($a['taxa'], 0) : '—' ?></td>
          <td class="n"><?= $a['pct_satisfeitos'] !== null ? pct($a['pct_satisfeitos'], 0) : '—' ?></td>
          <td class="n"><?= $a['media'] !== null ? num($a['media'], 2) : '—' ?></td>
          <td class="n" style="<?= (int)$a['baixas'] ? 'color:var(--vermelho-2);font-weight:600' : '' ?>"><?= num($a['baixas']) ?></td>
          <td class="n"><?= num($a['sistema']) ?></td>
          <td><?= h($a['motivo']) ?></td>
          <td class="n" style="color:var(--tinta-3)"><?= $a['media2'] !== null ? num($a['media2'], 2) : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php else: ?><div class="vazio">Sem dados no período.</div><?php endif; ?>
  </div>

  <div class="painel c12" id="respostas" data-tour="5" data-tour-titulo="O que os clientes disseram" data-tour-texto="Cada resposta com motivo ou comentário, com link para a conversa no iTalk. Use a planilha para levar ao pós-vendas.">
    <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start">
      <div><h3 class="cab-painel">O que os clientes disseram</h3><p class="leg">Respostas com motivo ou comentário, mais recentes primeiro</p></div>
      <a class="btn" href="<?= h(url(array('csv' => 1))) ?>">Baixar planilha (todas as respostas)</a>
    </div>
    <div class="abas">
      <a href="<?= h(url(array(), array('so'))) ?>" class="<?= $PQ_SO === '' ? 'ativa' : '' ?>">Motivo ou comentário</a>
      <a href="<?= h(url(array('so' => 'baixas'))) ?>" class="<?= $PQ_SO === 'baixas' ? 'ativa' : '' ?>">Só notas baixas</a>
      <a href="<?= h(url(array('so' => 'comentarios'))) ?>" class="<?= $PQ_SO === 'comentarios' ? 'ativa' : '' ?>">Só com comentário</a>
      <a href="<?= h(url(array('so' => 'sistema'))) ?>" class="<?= $PQ_SO === 'sistema' ? 'ativa' : '' ?>">Sistema com nota 1 a 3</a>
    </div>
    <?php if ($respP): foreach ($respP as $r): $sis = $r['motivo_sistema'] === true || $r['motivo_sistema'] === 't'; ?>
      <div class="resp">
        <div class="nota n<?= max(1, min(5, (int)$r['rating'])) ?>" title="Atendimento — <?= h($r['nota_titulo']) ?>: nota <?= (int)$r['rating'] ?> de 5"><?= $r['rating'] !== null ? (int)$r['rating'] : '–' ?></div>
        <div style="min-width:0;flex:1">
          <?php if ($r['comentario']): ?><p class="c">“<?= h($r['comentario']) ?>”</p><?php else: ?><p class="c sem">Sem comentário</p><?php endif; ?>
          <div class="meta">
            <span class="tag"><?= h($r['nota_titulo']) ?></span>
            <?php foreach (array_filter(array_map('trim', explode(';', (string)$r['motivo']))) as $m): ?><span class="tag <?= $ehSistema($m) ? 'sis' : 'cat' ?>"><?= h($m) ?></span><?php endforeach; ?>
            <?php if (strpos((string)$r['nota_origem'], 'texto') === 0): ?><span class="tag" title="O cliente escreveu em vez de clicar; a nota foi interpretada<?= $r['nota_origem'] === 'texto_ia' ? ' pela IA' : ' por palavras-chave' ?>">nota escrita</span><?php endif; ?>
            <span><?= h($r['contato_nome'] ? $r['contato_nome'] : 'Cliente') ?> · <?= h($r['atendente'] ? $r['atendente'] : ($r['agente_nome'] ? $r['agente_nome'] : 'Sem atendente')) ?>, <?= date('d/m H:i', strtotime($r['respondido_em'])) ?></span>
            <a href="<?= h($linkItalk($r['conversation_id'])) ?>" target="_blank" rel="noopener">Abrir no iTalk</a>
          </div>
          <?php if ($r['rating2'] !== null || $r['comentario2']): ?>
          <div class="meta" style="margin-top:8px">
            <span class="tag sis" title="2ª pergunta: sistema/solução (não conta para o atendente)">Sistema: <?= $r['rating2'] !== null ? h($r['nota2_titulo']) : 'sem nota' ?></span>
            <?php foreach (array_filter(array_map('trim', explode(';', (string)$r['motivo2']))) as $m): ?><span class="tag sis"><?= h($m) ?></span><?php endforeach; ?>
            <?php if ($r['comentario2']): ?><span style="color:var(--tinta-2)">“<?= h($r['comentario2']) ?>”</span><?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; else: ?><div class="vazio">Nada para mostrar com este filtro.</div><?php endif; ?>
  </div>
</div>
