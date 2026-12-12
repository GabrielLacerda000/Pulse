Pulse é uma plataforma de relacionamento e contato para pequenos negócios brasileiros: clínicas, autônomos, serviços locais e lojas. O WhatsApp é o canal principal. A sensação é de calma, ritmo e cuidado: ninguém é esquecido. Só tema claro por enquanto.

## Texto

- Escreva em português do Brasil, em frases com inicial maiúscula, tratando a pessoa por "você".
- Use palavras do dia a dia: "Parar de enviar mensagens", não "Opt-out"; "contato", não termos de um nicho só.
- O botão diz o que faz: "Enviar", "Pausar envio", "Agendar follow-up".
- Chame a IA de "Agente". Quando ela precisar de ajuda, o selo é sempre "Precisa de você".
- Sem emoji como ícone, sem ícone de brilho para IA, sem cruz médica nem imagens de um setor.

## Cor

- Base neutra: `background` atrás, painéis brancos `surface`, `surface-sunken` em áreas rebaixadas.
- `action` fica no botão principal, progresso e contadores. Links usam `action-text`.
- Temas: **Azul (padrão)** e Grafite. Escolhida uma cor, remova a outra.
- Balões: contato `surface-sunken`, Agente `bubble-agent`, você `bubble-user` com `on-bubble-user`.
- Etapas usam `stage-*` e `stage-*-soft`, sempre com o nome escrito.
- `attention` só para o que espera uma pessoa; `danger` para falha e descadastro; `success` para envio concluído.

## Contraste (WCAG AA)

Todos os pares de texto indicados nas notas dos tokens passam 4,5:1 nos dois temas; bordas de controle passam 3:1. No tema recomendado: `text` sobre `background` 14.9:1, `text-muted` sobre `surface-sunken` 5.6:1, `on-action` sobre `action` 5.7:1.

## Tipografia

- Manrope em tudo: títulos em peso 650 com espaçamento fechado, interface em 400 a 600.
- Corpo em 16px, listas em 14px. Nada abaixo de 13px em informação importante.

## Páginas, tabelas e formulários

- A área de conteúdo usa `page`; cartões, tabelas e campos usam `surface`. Nada de branco puro em área grande.
- Tabela: cabeçalho em `surface-sunken`, sem caixa alta, linhas de 60px, ações em botões de 40px com `title`.
- Formulário: rótulo acima, campos agrupados por assunto, ações no rodapé, erro sob o campo.
- Excluir pede confirmação e o botão repete a ação ("Excluir lead").

## Espaço, forma e profundidade

- Escala de 4px (`space-1` a `space-8`). Entre blocos use `space-5`; na margem da página, `space-6`.
- Botões em pílula (`radius-full`), campos em `radius-md`, painéis e balões em `radius-lg`.
- A aplicação é feita de painéis brancos com 8px entre si sobre `background`.
- Separe com borda fina `border`. `shadow-overlay` só em menus, diálogos e gavetas.
- Alvos de clique com 44px.

## O pulso

Duas batidas arredondadas, uma grande e uma pequena. Aparece no logo, nos estados vazios e na cadência de follow-up (dias 3, 5, 9 e 14, espaçados no tempo real). Não pode parecer monitor cardíaco.

## Ícones

Lucide, traço 1,75, 20px (18px dentro de botões), sempre na cor do texto ao redor. Item de menu recolhido tem nome no `title`.

## Responsivo

No celular, Conversas mostra uma coluna por vez e a barra lateral vira gaveta.

## Referências

Do estilo Relate vêm o azul, os botões em pílula e a densidade compacta. O arranjo de Conversas segue o modelo de caixa de entrada com painel de assistente. O pulso é próprio do Pulse.

## Telas adicionais
- **Campanhas:** lista, nova campanha e confirmação de início. Situação sempre com ícone e palavra.
- **Leads:** importar CSV em três passos (arquivo, colunas, resultado).
- **Configurações:** WhatsApp (QR e estados), menu do usuário, excluir modelo.
- **Acesso:** entrar e recuperar senha, sem a barra lateral.
- **Estados:** vazios, carregando, erro e confirmação. Esqueleto só pisca opacidade; mensagem de sucesso some em 4 segundos, erro não.
- **Celular:** Leads em cartões, lead, formulário e Agente com abas que rolam.
