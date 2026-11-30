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

CREATE TABLE IF NOT EXISTS auditoria.qa_validacao (
  conversation_id   int PRIMARY KEY,
  usuario           text,
  ia_resolvido      text,      -- o que a IA disse no momento da validação
  humano_resolvido  text NOT NULL CHECK (humano_resolvido IN ('sim', 'parcial', 'nao')),
  comentario        text,
  criado_em         timestamptz DEFAULT now()
);

-- Base do painel de qualidade: "resolvido" passa a ser o veredito final (humano, se houver; senão IA)
DROP VIEW IF EXISTS auditoria.vw_painel_qa;
CREATE VIEW auditoria.vw_painel_qa AS
SELECT q.conversation_id, q.analisado_em, q.modelo,
       q.msgs_cliente, q.msgs_atendente, q.msgs_bot, q.teve_humano, q.maior_espera_min, q.cliente_sem_resposta, q.duracao_min,
       COALESCE(v.humano_resolvido, q.resolvido) AS resolvido,
       q.resolvido                               AS resolvido_ia,
       v.humano_resolvido, v.usuario AS validado_por, v.criado_em AS validado_em, v.comentario AS validacao_comentario,
       q.nota_qa, q.criterios, q.falhas, q.sentimento_inicio, q.sentimento_fim, q.risco, q.desfecho, q.motivo_contato, q.assunto,
       q.resumo, q.categoria_falha, q.json,
       c.dia, c.semana, c.assignee_id, c.atendente, c.team_id, c.inbox_id, c.caixa_entrada,
       c.criada_em, c.primeira_resposta_min,
       s.nota AS nota_csat
FROM auditoria.qa_conversas q
JOIN auditoria.vw_painel_conversas c ON c.conversa = q.conversation_id
LEFT JOIN auditoria.qa_validacao v ON v.conversation_id = q.conversation_id
LEFT JOIN LATERAL (SELECT nota FROM auditoria.vw_painel_csat x WHERE x.conversa = q.conversation_id ORDER BY x.respondido_em DESC LIMIT 1) s ON true
WHERE q.resolvido IS NOT NULL;

-- Conversas antigas gravaram critérios vazios como lista ([]) em vez de objeto ({}); normaliza.
UPDATE auditoria.qa_conversas SET criterios = '{}'::jsonb WHERE criterios IS NOT NULL AND jsonb_typeof(criterios) <> 'object';
UPDATE auditoria.qa_conversas SET falhas = '[]'::jsonb WHERE falhas IS NOT NULL AND jsonb_typeof(falhas) <> 'array';
