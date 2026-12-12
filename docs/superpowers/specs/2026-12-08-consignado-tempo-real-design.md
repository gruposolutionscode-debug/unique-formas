# Consignado em tempo real — desenho (2026-12-08)

## Problema
Quando o cliente escaneia o QR Code e dá baixa num consignado (`consignado_cliente.php`), o painel administrativo só percebe ao recarregar manualmente a aba Consignados.

## Restrição determinante
A Hostinger compartilhada roda PHP sob demanda e **não mantém processo WebSocket persistente**. Servidor WebSocket real (Ratchet/Pusher/Soketi) exige serviço externo 24/7, fora do escopo aprovado.

## Alternativas consideradas
- **A) Polling curto no painel (ESCOLHIDA)** — `app.js` consulta `api.php?a=consignado&op=notificacoes` a cada ~5s; sem serviço novo, sem custo, funciona na Hostinger.
- **B) SSE via PHP** — rejeitada: cada conexão consome slot PHP e o LiteSpeed corta conexões longas no plano compartilhado.
- **C) Serviço WebSocket externo** — rejeitada pelo custo/manutenção; o gatilho no banco desta implementação facilita trocar o transporte depois.

## O que já existe (não muda)
- Baixa transacional em `consignado_cliente.php` (grava → notifica → commit).
- Tabela `consignado_notificacoes` com histórico `lida/não lida` — fonte da verdade; offline aparece ao voltar.
- Endpoint `consignado op=notificacoes` (autenticado + permissão `consignados/ver`).

## Desenho da implementação (somente `app.js`)
1. Estado `CONS.lastNotifId` (maior id de notificação já visto) e flag se o polling já foi inicializado.
2. Ao abrir a aba Consignados (e no boot, se logado com permissão), iniciar intervalo de ~5s **uma única vez**.
3. Cada tick: busca notificações; se houver `id` maior que o visto **e** não lida, dispara:
   - alerta sonoro via Web Audio (beep curto, sem arquivo externo) — respeitando política de autoplay: se o contexto estiver suspenso, tenta `resume()` e segue sem erro;
   - toast `notifySucesso` "Nova baixa de consignado! …" com número do consignado;
   - recarrega `CONS` (listar + notificações) e re-renderiza **somente se a aba atual for Consignados** (não interrompe quem está em outra aba nem em modal aberto).
4. Atualiza `lastNotifId` sempre (inclusive na primeira carga, para não alertar histórico antigo).
5. Falhas de rede no tick são absorvidas em silêncio (o próximo tick tenta de novo) — reconexão automática equivalente.
6. Sem alteração em `api.php`, banco ou página do cliente.

## Cuidados cobertos
1. Gravar primeiro: garantido pela transação existente; o polling só lê o que foi commitado.
2. Por empresa: hoje o sistema é single-tenant; o endpoint já exige sessão + permissão.
3. Canal privado: polling autenticado por sessão.
4. Não duplicar: comparação por `id` crescente; cada notificação alerta uma única vez por sessão.
5. Histórico offline: tabela `consignado_notificacoes` persiste; aparece ao voltar.
6. Reconexão: intervalo contínuo tolerante a falhas.
7. Simultâneo: todos os painéis abertos fazem polling e recebem.

## Fora de escopo
- WebSocket/SSE real e serviço externo.
- Notificações push (PWA/service worker).
- Mudanças de schema ou de `api.php`.
