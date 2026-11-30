-- =====================================================================
-- 06 — Detalhamento da auditoria por IA e validação humana. Idempotente.
-- A validação humana corrige o veredito da IA no indicador e mede a precisão da IA.
-- =====================================================================

-- O que aconteceu de fato em cada conversa (ver $DESFECHOS em src/qa.php). NULL = ainda não relida pela IA.
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS desfecho text;
-- Conversas sem mensagem do cliente já são conhecidas sem IA
UPDATE auditoria.qa_conversas SET desfecho = 'sem_mensagem_cliente'
 WHERE desfecho IS NULL AND resolvido = 'incerto' AND COALESCE(msgs_cliente, 0) = 0;
-- Relê aos poucos as conversas antigas para preencher o desfecho (pode desligar em Configurações)
INSERT INTO auditoria.config (chave, valor) VALUES ('qa_reclassificar', '1') ON CONFLICT (chave) DO NOTHING;
CREATE INDEX IF NOT EXISTS ix_qa_desfecho_pend ON auditoria.qa_conversas (analisado_em) WHERE desfecho IS NULL;

-- Fatos objetivos de cada conversa, tirados das mensagens sem IA (preenchidos aos poucos pelo agendador)
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS ultimo_quem text;            -- cliente | suporte
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS ultima_resp_status text;     -- status da última msg do suporte: read | delivered | sent | failed
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS so_cumprimento boolean;      -- todas as mensagens do cliente são só cumprimento
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS encerrado_tipo text;         -- atendente | automacao | bot
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS encerrado_nome text;
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS silencio_min numeric;        -- minutos entre a última mensagem e o encerramento
ALTER TABLE auditoria.qa_conversas ADD COLUMN IF NOT EXISTS fatos_em timestamptz;
CREATE INDEX IF NOT EXISTS ix_qa_fatos_pend ON auditoria.qa_conversas (analisado_em) WHERE fatos_em IS NULL;
INSERT INTO auditoria.config (chave, valor) VALUES ('qa_min_inatividade', '10') ON CONFLICT (chave) DO NOTHING;

-- Situação de cada conversa: junta o que a IA leu (desfecho) com os fatos das mensagens.
CREATE OR REPLACE FUNCTION auditoria.situacao(desfecho text, msgs_cliente int, so_cumprimento boolean, ultima_resp_status text, humano boolean)
RETURNS text LANGUAGE sql IMMUTABLE AS $$
  SELECT CASE
    WHEN desfecho = 'sem_mensagem_cliente' OR (NOT humano AND COALESCE(msgs_cliente, 1) = 0) THEN 'sem_mensagem_cliente'
    WHEN desfecho = 'so_cumprimento' OR (NOT humano AND COALESCE(so_cumprimento, false)) THEN 'so_cumprimento'
    WHEN desfecho = 'nao_e_atendimento' THEN 'nao_e_atendimento'
    WHEN desfecho = 'resolvido_confirmado' THEN 'resolvido_confirmado'
    WHEN desfecho = 'resolvido_sem_retorno' AND ultima_resp_status = 'read' THEN 'solucao_visualizada'
    WHEN desfecho = 'resolvido_sem_retorno' THEN 'solucao_sem_retorno'
    WHEN desfecho = 'aguardando_cliente' THEN 'explicou_e_sumiu'
    WHEN desfecho IN ('encaminhado', 'nao_resolvido', 'sem_resposta') THEN desfecho
    ELSE 'em_analise' END
$$;

CREATE TABLE IF NOT EXISTS auditoria.qa_validacao (
  conversation_id   int PRIMARY KEY,
  usuario           text,
  ia_resolvido      text,      -- o que a IA disse no momento da validação
  humano_resolvido  text NOT NULL CHECK (humano_resolvido IN ('sim', 'parcial', 'nao')),
  comentario        text,
  criado_em         timestamptz DEFAULT now()
);
-- a pessoa também pode marcar "fora da conta" (sem pedido para avaliar)
ALTER TABLE auditoria.qa_validacao DROP CONSTRAINT IF EXISTS qa_validacao_humano_resolvido_check;
ALTER TABLE auditoria.qa_validacao ADD CONSTRAINT qa_validacao_humano_resolvido_check CHECK (humano_resolvido IN ('sim', 'parcial', 'nao', 'incerto'));
ALTER TABLE auditoria.qa_validacao ADD COLUMN IF NOT EXISTS ia_desfecho text;      -- desfecho da IA no momento da conferência
ALTER TABLE auditoria.qa_validacao ADD COLUMN IF NOT EXISTS humano_desfecho text;  -- o que a pessoa diz que aconteceu

-- Base do painel de qualidade: "resolvido" passa a ser o veredito final (humano, se houver; senão IA)
DROP VIEW IF EXISTS auditoria.vw_painel_qa;
CREATE VIEW auditoria.vw_painel_qa AS
SELECT q.conversation_id, q.analisado_em, q.modelo,
       q.msgs_cliente, q.msgs_atendente, q.msgs_bot, q.teve_humano, q.maior_espera_min, q.cliente_sem_resposta, q.duracao_min,
       -- fatos das mensagens prevalecem: só cumprimento / sem mensagem do cliente / não é atendimento ficam fora da conta
       COALESCE(v.humano_resolvido, r.resolvido_ia) AS resolvido,
       r.resolvido_ia,
       v.humano_resolvido, v.usuario AS validado_por, v.criado_em AS validado_em, v.comentario AS validacao_comentario,
       q.nota_qa, q.criterios, q.falhas, q.sentimento_inicio, q.sentimento_fim, q.risco,
       COALESCE(v.humano_desfecho, q.desfecho) AS desfecho, q.desfecho AS desfecho_ia, v.humano_desfecho,
       auditoria.situacao(COALESCE(v.humano_desfecho, q.desfecho), q.msgs_cliente, q.so_cumprimento, q.ultima_resp_status, v.humano_desfecho IS NOT NULL) AS situacao,
       auditoria.situacao(q.desfecho, q.msgs_cliente, q.so_cumprimento, q.ultima_resp_status, false) AS situacao_ia,
       q.ultimo_quem, q.ultima_resp_status, q.so_cumprimento, q.encerrado_tipo, q.encerrado_nome, q.silencio_min, q.fatos_em,
       q.motivo_contato, q.assunto,
       q.resumo, q.categoria_falha, q.json,
       c.dia, c.semana, c.assignee_id, c.atendente, c.team_id, c.inbox_id, c.caixa_entrada,
       c.criada_em, c.primeira_resposta_min,
       s.nota AS nota_csat
FROM auditoria.qa_conversas q
JOIN auditoria.vw_painel_conversas c ON c.conversa = q.conversation_id
LEFT JOIN auditoria.qa_validacao v ON v.conversation_id = q.conversation_id
CROSS JOIN LATERAL (SELECT CASE WHEN auditoria.situacao(q.desfecho, q.msgs_cliente, q.so_cumprimento, q.ultima_resp_status, false)
                                     IN ('so_cumprimento', 'nao_e_atendimento', 'sem_mensagem_cliente') THEN 'incerto'
                                ELSE q.resolvido END AS resolvido_ia) r
LEFT JOIN LATERAL (SELECT nota FROM auditoria.vw_painel_csat x WHERE x.conversa = q.conversation_id ORDER BY x.respondido_em DESC LIMIT 1) s ON true
WHERE q.resolvido IS NOT NULL;

-- Conversas antigas gravaram critérios vazios como lista ([]) em vez de objeto ({}); normaliza.
UPDATE auditoria.qa_conversas SET criterios = '{}'::jsonb WHERE criterios IS NOT NULL AND jsonb_typeof(criterios) <> 'object';
UPDATE auditoria.qa_conversas SET falhas = '[]'::jsonb WHERE falhas IS NOT NULL AND jsonb_typeof(falhas) <> 'array';
