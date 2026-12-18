-- =====================================================================
-- 18 — Indicadores do OKR 2027 (regras do diretor, 18/12/2026). Idempotente.
--   1 CSAT (cliente + AuditorIA, top-2-box) · 2 AuditorIA · 3 Qualidade (IA, 0–100)
--   4 Tempo médio de resolução · 5 RPC (resolução no primeiro contato, janela de 7 dias)
-- Pontos ainda em aberto com a diretoria ficam em auditoria.config (Configurações > Indicadores 2027).
-- =====================================================================

INSERT INTO auditoria.config (chave, valor) VALUES
  ('okr_ativo',               '1'),
  ('meta_okr_csat',           '92'),
  ('meta_okr_encantamento',   '40'),
  ('meta_okr_auditoria',      '92'),
  ('meta_okr_qualidade',      '85'),
  ('meta_okr_tempo_h',        '3'),
  ('meta_okr_rpc',            '80'),
  ('okr_amostra_min',         '30'),     -- abaixo disso: aviso "amostra pequena", fora de metas e bônus
  ('okr_janela_cliente_h',    '24'),     -- a AuditorIA só vale para quem não avaliou depois deste prazo
  ('okr_rpc_dias',            '7'),      -- janela de retorno do mesmo problema
  ('okr_incluir_guta',        '0'),      -- 1 = conversas só com a Guta também entram no universo
  ('okr_horas_uteis',         '1'),      -- 1 = tempo em horas úteis (expediente abaixo); 0 = horas corridas
  ('okr_expediente_ini',      '08:00'),
  ('okr_expediente_fim',      '18:00'),
  ('okr_expediente_dias',     '1,2,3,4,5'), -- 1 = segunda ... 7 = domingo
  ('okr_calib_aud_min',       '90'),     -- concordância mínima IA × cliente
  ('okr_calib_aud_modo',      'positivo'),  -- positivo = positivo × negativo; exata = mesma categoria
  ('okr_calib_qa_pct',        '10'),     -- amostra mensal conferida pela supervisora (% dos contatos auditados)
  ('okr_calib_qa_tolerancia', '10'),     -- |nota IA − nota humana| até isto conta como concordância
  ('okr_calib_qa_min',        '90'),     -- % mínimo de concordância
  ('okr_escala_inicio',       '')        -- dia em que a escala nova (Insatisfeito / Satisfeito / Muito Satisfeito) passou a valer
ON CONFLICT (chave) DO NOTHING;

-- Dias fora dos indicadores (queda de sistema, falha no disparo da pesquisa, mudança de nota fiscal...)
CREATE TABLE IF NOT EXISTS auditoria.dias_excluidos (
  dia       date PRIMARY KEY,
  motivo    text NOT NULL,
  usuario   text,
  criado_em timestamptz DEFAULT now()
);

-- Leitura da IA no formato 2027 (qa_versao = 2)
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS qa_versao int NOT NULL DEFAULT 1;
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS aud_csat text;          -- muito_satisfeito | satisfeito | insatisfeito | nao_avaliavel
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS aud_csat_motivo text;   -- sinal observado na conversa
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS q_tecnica int;          -- 0–100, só a conduta do atendente humano
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS q_cordialidade int;
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS q_clareza int;
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS q_nota int;             -- técnica 40% + cordialidade 30% + clareza 30%
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS q_graves jsonb;         -- falhas graves que derrubaram a dimensão
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS retorno_de int;         -- conversa anterior do mesmo cliente sobre o mesmo problema
CREATE INDEX IF NOT EXISTS ix_qa_retorno ON auditoria.qa_conversas (retorno_de) WHERE retorno_de IS NOT NULL;
CREATE INDEX IF NOT EXISTS ix_qa_versao ON auditoria.qa_conversas (qa_versao);
CREATE INDEX IF NOT EXISTS ix_conv_contato ON espelho.conversations (contact_id, created_at);
CREATE INDEX IF NOT EXISTS ix_wh_status ON auditoria.webhook_eventos (conversation_id, evento, status);
CREATE INDEX IF NOT EXISTS ix_csat_conv ON espelho.csat (conversation_id);

-- Calibração da Qualidade: a supervisora dá a própria nota sem ver a da IA
CREATE TABLE IF NOT EXISTS auditoria.qa_calibracao (
  conversation_id int PRIMARY KEY,
  usuario         text,
  tecnica         int NOT NULL CHECK (tecnica BETWEEN 0 AND 100),
  cordialidade    int NOT NULL CHECK (cordialidade BETWEEN 0 AND 100),
  clareza         int NOT NULL CHECK (clareza BETWEEN 0 AND 100),
  nota            int NOT NULL CHECK (nota BETWEEN 0 AND 100),
  ia_nota         int,                 -- nota da IA no momento da conferência
  comentario      text,
  criado_em       timestamptz DEFAULT now()
);

-- Horas entre dois instantes: úteis (expediente configurado, horário de Brasília) ou corridas
CREATE OR REPLACE FUNCTION auditoria.horas_uteis(ini timestamptz, fim timestamptz) RETURNS numeric LANGUAGE sql STABLE AS $$
  SELECT CASE
    WHEN ini IS NULL OR fim IS NULL OR fim <= ini THEN NULL
    WHEN COALESCE(auditoria.cfg('okr_horas_uteis'), '1') <> '1' THEN round((extract(epoch FROM fim - ini) / 3600.0)::numeric, 4)
    ELSE (
      SELECT round((COALESCE(sum(GREATEST(0, extract(epoch FROM LEAST(x.lf, d.dia + x.tf) - GREATEST(x.li, d.dia + x.ti)))), 0) / 3600.0)::numeric, 4)
      FROM (SELECT ini AT TIME ZONE 'America/Sao_Paulo' AS li,
                   fim AT TIME ZONE 'America/Sao_Paulo' AS lf,
                   COALESCE(NULLIF(btrim(auditoria.cfg('okr_expediente_ini')), ''), '08:00')::time AS ti,
                   COALESCE(NULLIF(btrim(auditoria.cfg('okr_expediente_fim')), ''), '18:00')::time AS tf,
                   string_to_array(regexp_replace(COALESCE(auditoria.cfg('okr_expediente_dias'), '1,2,3,4,5'), '[^0-9,]', '', 'g'), ',') AS dias) x
      CROSS JOIN LATERAL (SELECT g::date AS dia FROM generate_series(x.li::date, x.lf::date, interval '1 day') g) d
      WHERE extract(isodow FROM d.dia)::text = ANY (x.dias)
    )
  END
$$;

-- 1 linha por conversa com tudo que os 5 indicadores precisam
DROP VIEW IF EXISTS auditoria.vw_okr;
DROP VIEW IF EXISTS auditoria.vw_okr_base;
CREATE VIEW auditoria.vw_okr_base AS
SELECT c.conversa, c.dia, c.criada_em, c.assignee_id, c.atendente, c.team_id, c.inbox_id, c.resolvida,
       cv.contact_id,
       cv.created_at                                                          AS aberta_em,
       -- encerramento = primeira vez que a conversa foi resolvida (o atendente encerrou); o adiamento da pesquisa não conta
       COALESCE(ev.resolvida_em, CASE WHEN c.resolvida THEN cv.last_activity_at END) AS encerrada_em,
       (ev.resolvida_em IS NULL)                                              AS encerramento_estimado,
       (q.resolvido IS NOT NULL)                                              AS auditada,
       COALESCE(q.qa_versao, 0)                                               AS qa_versao,
       COALESCE(q.teve_humano, c.assignee_id IS NOT NULL)                     AS humano,
       q.aud_csat, q.aud_csat_motivo, q.q_tecnica, q.q_cordialidade, q.q_clareza, q.q_nota, q.retorno_de,
       COALESCE(v.humano_desfecho, q.desfecho)                                AS desfecho,
       CASE WHEN q.resolvido IS NULL THEN NULL
            ELSE auditoria.situacao(COALESCE(v.humano_desfecho, q.desfecho), q.msgs_cliente, q.so_cumprimento, q.ultima_resp_status, v.humano_desfecho IS NOT NULL) END AS situacao,
       cs.nota                                                                AS nota_cliente,
       rt.retorno                                                             AS retorno_em,
       (dx.dia IS NOT NULL)                                                   AS dia_excluido
FROM auditoria.vw_painel_conversas c
JOIN espelho.conversations cv ON cv.id = c.conversa
LEFT JOIN auditoria.qa_conversas q ON q.conversation_id = c.conversa
LEFT JOIN auditoria.qa_validacao v ON v.conversation_id = c.conversa
LEFT JOIN LATERAL (SELECT min(e.recebido_em) AS resolvida_em FROM auditoria.webhook_eventos e
                   WHERE e.conversation_id = c.conversa AND e.evento = 'conversation_status_changed'
                     AND e.status = 'resolved' AND e.recebido_em >= cv.created_at) ev ON true
LEFT JOIN LATERAL (SELECT x.nota FROM auditoria.vw_painel_csat x WHERE x.conversa = c.conversa ORDER BY x.respondido_em DESC LIMIT 1) cs ON true
LEFT JOIN LATERAL (SELECT min(r.conversation_id) AS retorno
                   FROM auditoria.qa_conversas r JOIN espelho.conversations rc ON rc.id = r.conversation_id
                   WHERE r.retorno_de = c.conversa AND rc.created_at > cv.created_at
                     AND rc.created_at <= cv.created_at + (COALESCE(NULLIF(auditoria.cfg('okr_rpc_dias'), ''), '7')::int * interval '1 day')) rt ON true
LEFT JOIN auditoria.dias_excluidos dx ON dx.dia = c.dia;

CREATE VIEW auditoria.vw_okr AS
SELECT b.*,
       -- quem avaliou: cliente (sempre tem precedência), IA (sem resposta depois da janela), sem pedido a avaliar ou ainda aguardando
       CASE WHEN b.nota_cliente IS NOT NULL THEN 'cliente'
            WHEN b.nao_avaliavel THEN 'nao_avaliavel'
            WHEN b.aud_csat IN ('muito_satisfeito', 'satisfeito', 'insatisfeito')
                 AND b.encerrada_em <= now() - (COALESCE(NULLIF(auditoria.cfg('okr_janela_cliente_h'), ''), '24')::numeric * interval '1 hour') THEN 'ia'
            ELSE 'pendente' END AS fonte,
       CASE WHEN b.nota_cliente IS NOT NULL THEN b.classe_cliente
            WHEN NOT b.nao_avaliavel AND b.aud_csat IN ('muito_satisfeito', 'satisfeito', 'insatisfeito')
                 AND b.encerrada_em <= now() - (COALESCE(NULLIF(auditoria.cfg('okr_janela_cliente_h'), ''), '24')::numeric * interval '1 hour') THEN b.aud_csat
       END AS classe,
       -- calibração da AuditorIA: contatos com as duas vias
       CASE WHEN b.nota_cliente IS NOT NULL AND b.aud_csat IN ('muito_satisfeito', 'satisfeito', 'insatisfeito')
            THEN CASE WHEN COALESCE(auditoria.cfg('okr_calib_aud_modo'), 'positivo') = 'exata' THEN b.classe_cliente = b.aud_csat
                      ELSE (b.nota_cliente >= 4) = (b.aud_csat IN ('muito_satisfeito', 'satisfeito')) END
       END AS calib_concorda,
       auditoria.horas_uteis(b.aberta_em, b.encerrada_em) AS horas_resolucao
FROM (
  SELECT x.*,
         COALESCE(x.situacao IN ('so_cumprimento', 'nao_e_atendimento', 'sem_mensagem_cliente') OR x.aud_csat = 'nao_avaliavel', false) AS nao_avaliavel,
         (x.resolvida AND NOT x.dia_excluido AND x.retorno_em IS NULL
          AND (x.humano OR COALESCE(auditoria.cfg('okr_incluir_guta'), '0') = '1'))                                       AS no_universo,
         (x.resolvida AND NOT x.dia_excluido AND x.retorno_de IS NULL
          AND (x.humano OR COALESCE(auditoria.cfg('okr_incluir_guta'), '0') = '1'))                                       AS primeiro_contato,
         CASE WHEN x.nota_cliente >= 5 THEN 'muito_satisfeito' WHEN x.nota_cliente = 4 THEN 'satisfeito'
              WHEN x.nota_cliente IS NOT NULL THEN 'insatisfeito' END                                                      AS classe_cliente
  FROM auditoria.vw_okr_base x
) b;

-- Escala 2027 na pesquisa do WhatsApp: troca o padrão (Bom / Regular / Ruim) pela escala nova.
-- Só mexe se a configuração ainda for o padrão antigo; a nota continua de 1 a 5 (5 = Muito Satisfeito, 4 = Satisfeito, 1 = Insatisfeito).
WITH troca AS (
  UPDATE auditoria.config SET valor = E'😊 Muito Satisfeito|5\n🙂 Satisfeito|4\n😞 Insatisfeito|1'
  WHERE chave = 'csat_wa_notas' AND valor = E'😊 Bom|5\n😐 Regular|3\n😞 Ruim|1'
  RETURNING 1
)
UPDATE auditoria.config SET valor = to_char((now() AT TIME ZONE 'America/Sao_Paulo')::date, 'YYYY-MM-DD')
WHERE chave = 'okr_escala_inicio' AND COALESCE(valor, '') = '' AND EXISTS (SELECT 1 FROM troca);

-- Resumo da pesquisa (aba Configurações) por faixa de nota, que vale para qualquer escala
DROP VIEW IF EXISTS auditoria.vw_csat_whatsapp_resumo;
CREATE VIEW auditoria.vw_csat_whatsapp_resumo AS
SELECT conta_id,
       count(*)                                                    AS enviadas,
       count(*) FILTER (WHERE rating IS NOT NULL)                  AS respondidas,
       round(100.0 * count(*) FILTER (WHERE rating IS NOT NULL) / NULLIF(count(*), 0), 1) AS taxa_resposta_pct,
       count(*) FILTER (WHERE rating >= 4)                         AS bom,
       count(*) FILTER (WHERE rating = 3)                          AS regular,
       count(*) FILTER (WHERE rating <= 2)                         AS ruim,
       count(*) FILTER (WHERE comentario IS NOT NULL)              AS com_comentario,
       count(*) FILTER (WHERE etapa = 'interrompida')              AS interrompidas,
       count(*) FILTER (WHERE etapa = 'erro')                      AS erros
FROM auditoria.csat_whatsapp
GROUP BY conta_id;
