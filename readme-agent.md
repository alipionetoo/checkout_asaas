# Ritual de Inicializacao do Agente

Este arquivo e o ponto de entrada obrigatorio para qualquer agente de IA no projeto.

## Ordem de leitura (sempre)
1. `AGENTS.md`
2. `doc/contexto-sessao.md`
3. `doc/kanban.md`
4. `doc/oraculo.md`
5. `.codex/memory/MEMORY.md`
6. `.codex/memory/ERRORS.md`

## Objetivo operacional
- Retomar contexto sem depender de historico de chat.
- Evitar mudanca de arquitetura sem aprovacao.
- Manter rastreabilidade de decisoes e execucao.

## Regras de execucao
- Nao iniciar implementacao sem validar tarefa ativa em `doc/kanban.md`.
- Ao concluir etapa, atualizar `doc/contexto-sessao.md`.
- Toda decisao arquitetural deve ser registrada em `doc/oraculo.md`.
- Todo erro relevante deve ser registrado em `.codex/memory/ERRORS.md`.

## Encerramento de sessao
- Atualizar `doc/contexto-sessao.md` (feito, pendente, proximos passos).
- Atualizar `doc/kanban.md` (status real das tarefas).
- Registrar resumo em `diario/AAAA-MM.md`.
