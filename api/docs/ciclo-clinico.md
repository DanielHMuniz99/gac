# Plataforma Clínica --- Planejamento Técnico e Fluxo do Ciclo Clínico

**Status:** proposta inicial de arquitetura e regras de negócio\
**Escopo desta documentação:** processo clínico do ciclo, do início do
acompanhamento até revisão, reavaliação e encerramento.\
**Fora do escopo:** cadastro de empresas, cadastro de pacientes,
autenticação, agenda, calendário e agendamento.

------------------------------------------------------------------------

## 1. Objetivo

Recriar a plataforma clínica originalmente desenvolvida em PHP puro
utilizando uma arquitetura moderna baseada em:

-   **Backend:** Laravel + PHP, expondo uma API REST.
-   **Frontend:** Vue.js 3 + TypeScript + Vite.
-   **Banco de dados:** MySQL 8.4.
-   **Autenticação:** sessão Laravel com CSRF no login inicial; o uso
    de Laravel Sanctum permanece uma possibilidade para necessidades futuras.
-   **Testes:** Pest ou PHPUnit, com foco em regras de domínio,
    autorização e fluxo clínico.
-   **Python:** opcional e posterior, apenas quando existir um caso de
    uso independente e justificável.

O projeto deve demonstrar capacidade de estruturar um domínio real,
implementar regras de negócio, proteger dados multiempresa, testar
comportamentos e manter histórico clínico confiável. O GitHub Copilot
será utilizado como ferramenta de apoio à implementação, não como
substituto das decisões arquiteturais ou da revisão de código.

## 2. Princípios de domínio

1.  **O ciclo clínico é a unidade de acompanhamento.** Um paciente pode
    ter vários ciclos ao longo do tempo.
2.  **O ciclo mantém seu próprio histórico.** Encerrar ou reabrir um
    acompanhamento não deve apagar informações anteriores.
3.  **Dados clínicos concluídos são rastreáveis.** Correções devem gerar
    registro/versionamento, e não sobrescritas silenciosas.
4.  **Rascunho não é conclusão.** Cada artefato clínico possui estados
    explícitos.
5.  **O PTI é versionado.** Revisões não apagam versões previamente
    aprovadas.
6.  **Protocolos de avaliação são distintos do PTI.** Resultados de
    instrumentos não devem ser confundidos com metas de intervenção.
7.  **A aplicação não impõe uma única metodologia clínica universal.** O
    fluxo deve admitir variações justificadas conforme o caso e os
    protocolos adotados.
8.  **Segurança multiempresa é obrigatória.** Toda consulta e mutação de
    dados clínicos deve respeitar o escopo da empresa autorizada.
9.  **Sem agenda na primeira versão.** O registro de uma sessão clínica
    não depende de módulo de calendário ou agendamento.
10. **Ações relevantes devem ser auditáveis.** O sistema deve registrar
    quem realizou a ação e quando, respeitando os requisitos de
    privacidade aplicáveis.

## 3. Modelo conceitual do ciclo

Entidades sugeridas:

-   `treatment_cycles`: ciclo de acompanhamento clínico.
-   `anamneses`: anamnese vinculada ao ciclo, com histórico de revisões
    quando necessário.
-   `assessments`: avaliações realizadas no ciclo.
-   `assessment_protocols`: catálogo/configuração dos protocolos
    disponíveis.
-   `assessment_results`: resultados por domínio, item ou habilidade,
    conforme o protocolo.
-   `treatment_plans`: versões do Plano Terapêutico Individualizado
    (PTI).
-   `treatment_goals`: objetivos e metas vinculados a uma versão do PTI.
-   `intervention_programs`: programas ou conjuntos de atividades
    derivados de objetivos, quando a metodologia utilizada exigir essa
    separação.
-   `session_notes`: registros de sessões/intervenções, sem dependência
    de agendamento.
-   `goal_measurements`: observações e medidas de progresso vinculadas a
    metas.
-   `clinical_documents`: documentos clínicos gerados ou anexados, se
    necessário.
-   `clinical_audit_events`: eventos de auditoria das ações clínicas
    relevantes.

A modelagem final deve ser validada durante o desenho do banco. Nem toda
entidade precisa virar uma tabela independente na primeira versão; a
separação deve refletir regras de negócio reais e permitir evolução sem
abstrações prematuras.

### Relações principais

-   Um paciente pode possuir muitos ciclos.
-   Um ciclo pertence a um paciente e a uma empresa.
-   Um ciclo pode ter uma ou mais versões/revisões de anamnese.
-   Um ciclo pode ter várias avaliações, inclusive avaliações de
    protocolos diferentes.
-   Um ciclo pode ter várias versões do PTI, mas **no máximo uma versão
    em construção e no máximo uma versão vigente por ciclo**. A
    aplicação deve impedir estados conflitantes e validar a transição
    entre versões.
-   Uma versão do PTI possui várias metas.
-   Uma meta pode ter registros de progresso e estar relacionada a um
    programa de intervenção, quando aplicável.
-   Um ciclo pode ter muitos registros de sessão/intervenção.
-   Todos os registros clínicos devem ser vinculáveis ao ciclo e ao
    escopo de empresa correto.

## 4. Fluxo clínico de ponta a ponta

### Etapa 1 --- Abrir o ciclo clínico

**Objetivo:** iniciar um novo período formal de acompanhamento para um
paciente já cadastrado.

O ciclo deve registrar, no mínimo:

-   paciente;
-   empresa proprietária dos dados;
-   profissional responsável inicial;
-   data de início;
-   motivo/objetivo geral do acompanhamento;
-   status do ciclo;
-   observações iniciais, se necessárias.

**Estado inicial sugerido:** `in_progress` ou `intake`, conforme a
convenção escolhida para os estados.

**Regras:**

-   O paciente precisa existir e pertencer ao mesmo escopo de empresa.
-   O profissional precisa estar autorizado a atuar naquele escopo.
-   A criação de um novo ciclo não deve sobrescrever ciclos anteriores.
-   A abertura do ciclo não significa que a avaliação ou o PTI estejam
    concluídos.

### Etapa 2 --- Anamnese

**Objetivo:** reunir o histórico e o contexto necessários para orientar
a avaliação e o planejamento clínico.

Conteúdo possível, conforme a área clínica e o formulário adotado:

-   identificação contextual e composição familiar;
-   histórico de desenvolvimento e saúde relevante;
-   queixa principal e objetivos informados;
-   histórico de intervenções;
-   habilidades, dificuldades e prioridades relatadas;
-   outras informações pertinentes à metodologia clínica.

**Estados sugeridos:** `draft`, `completed`, `amended`.

**Regras:**

-   A anamnese pode ser salva parcialmente como rascunho.
-   A conclusão deve registrar profissional e data/hora.
-   Uma anamnese concluída não deve ser editada silenciosamente.
    Correções posteriores devem gerar revisão ou adendo rastreável.
-   A anamnese fornece contexto, mas não substitui a avaliação baseada
    em protocolos.
-   O sistema deve permitir indicar que informações ainda estão
    pendentes, sem inventar valores ou obrigar preenchimento de campos
    que não se aplicam.

### Etapa 3 --- Avaliação clínica e protocolos

**Objetivo:** caracterizar o repertório atual, identificar necessidades
e reunir evidências para o planejamento.

O profissional seleciona o protocolo adequado à população, ao objetivo e
à sua atuação. Exemplos possíveis incluem VB-MAPP e ABLLS-R, desde que o
uso seja compatível com a licença, as permissões e as regras do
instrumento.

Uma avaliação deve registrar:

-   protocolo e versão utilizados;
-   profissional responsável;
-   data ou período de aplicação;
-   itens/domínios avaliados;
-   resultados e observações;
-   limitações, itens não aplicáveis ou não avaliados;
-   conclusão/síntese clínica;
-   estado da avaliação.

**Estados sugeridos:** `draft`, `in_progress`, `completed`, `amended`.

**Regras:**

-   Uma avaliação pode ocorrer em mais de uma etapa.
-   O sistema deve distinguir item não avaliado de resultado zero,
    negativo ou ausente.
-   A pontuação deve seguir as regras do instrumento configurado; não se
    devem inventar fórmulas ou critérios genéricos.
-   A conclusão da avaliação deve preservar os resultados que
    fundamentaram a síntese.
-   Uma nova avaliação deve criar um novo registro ou versão, sem apagar
    o histórico anterior.
-   Resultados de protocolos diferentes devem continuar distinguíveis.
-   O sistema pode permitir iniciar um rascunho de PTI antes da
    conclusão de todas as avaliações, se a metodologia permitir, mas
    deve deixar explícitas as pendências e impedir a aprovação quando os
    requisitos clínicos definidos não forem atendidos.

### Etapa 4 --- Síntese e planejamento do PTI

**Objetivo:** converter as informações da anamnese e das avaliações em
objetivos terapêuticos individualizados e acompanháveis.

O PTI deve conter, conforme o modelo clínico definido:

-   identificação do ciclo e do paciente;
-   versão do plano;
-   justificativa/síntese clínica;
-   pontos fortes e necessidades prioritárias;
-   objetivos gerais;
-   metas específicas e mensuráveis;
-   critérios de domínio ou progresso;
-   estratégias/intervenções previstas;
-   contexto ou condições de aplicação;
-   responsáveis e data de revisão prevista, quando aplicável;
-   referências às avaliações que embasaram as decisões.

Cada meta deve conter, quando aplicável:

-   descrição objetiva;
-   linha de base ou medida inicial, se disponível;
-   critério de sucesso/domínio;
-   método de mensuração;
-   frequência ou oportunidade de coleta, conforme a metodologia;
-   status;
-   vínculo com o objetivo geral;
-   observações e justificativa clínica.

**Estados sugeridos do PTI:** `draft`, `active`, `superseded`, `closed`.

**Regras essenciais:**

-   Pode existir no máximo um PTI em construção e um PTI vigente por
    ciclo. A implementação deve validar as transições e evitar
    concorrência.
-   A aprovação/publicação de uma nova versão deve marcar a versão
    anterior como substituída, preservando seu conteúdo e histórico.
-   A versão vigente deve ser identificável sem depender de inferências
    feitas no frontend.
-   Alterar um PTI vigente não deve reescrever o documento aprovado.
    Deve ser criada uma nova versão em rascunho.
-   Metas concluídas, suspensas ou substituídas devem manter seus
    registros históricos.
-   As metas devem ser vinculadas à versão do PTI em que foram
    definidas.
-   O sistema deve registrar autor, data/hora e motivo da revisão,
    quando aplicável.

### Etapa 5 --- Programas e execução das intervenções

**Objetivo:** operacionalizar o PTI em atividades e registrar o que
ocorreu na prática.

Se a metodologia exigir, objetivos e metas podem ser desdobrados em
programas, procedimentos ou conjuntos de habilidades. Essa camada deve
ser configurável e não deve ser criada apenas por conveniência técnica.

Cada registro de sessão/intervenção pode incluir:

-   ciclo e paciente;
-   profissional responsável;
-   data/hora efetiva da intervenção;
-   metas trabalhadas;
-   atividades ou procedimentos realizados;
-   resposta observada;
-   medidas coletadas;
-   barreiras, intercorrências ou observações relevantes;
-   próximos passos;
-   estado do registro.

**Estados sugeridos:** `draft`, `completed`, `amended`.

**Regras:**

-   Não é necessário criar agendamento para registrar uma sessão.
-   Um registro concluído deve preservar autor e data/hora.
-   Correções posteriores devem ser rastreáveis.
-   O registro deve referenciar as metas e a versão do PTI relevantes
    para o atendimento, de modo que alterações futuras no plano não
    distorçam o contexto histórico.
-   O profissional só pode registrar ou consultar informações dentro do
    escopo autorizado.
-   Não se deve presumir que toda sessão trabalhe todas as metas ou que
    toda meta seja medida em cada sessão.

### Etapa 6 --- Monitoramento de progresso

**Objetivo:** acompanhar evolução com base em registros observáveis, sem
reduzir a análise clínica a um único indicador.

O sistema consolida medidas vinculadas às metas, preservando:

-   valor/observação;
-   unidade ou escala;
-   data da coleta;
-   profissional que registrou;
-   contexto e método de mensuração;
-   referência à meta e ao PTI correspondente.

A interface poderá exibir gráficos e séries temporais quando houver
dados suficientes e comparáveis.

**Regras:**

-   Não misturar medidas de escalas incompatíveis.
-   Não interpretar ausência de registro como ausência de progresso.
-   Exibir a origem dos dados e o período analisado.
-   Permitir que o profissional registre uma interpretação clínica,
    distinta dos valores brutos.
-   Cálculos derivados devem ser testados e documentados.
-   Resultados agregados não substituem o julgamento clínico.

### Etapa 7 --- Revisão do PTI

**Objetivo:** decidir se as metas e estratégias continuam adequadas.

A revisão pode resultar em:

-   manter o plano vigente;
-   alterar estratégias;
-   concluir, suspender ou substituir metas;
-   criar novas metas;
-   iniciar uma nova versão do PTI;
-   recomendar ou registrar uma reavaliação formal.

**Regras:**

-   Registrar data, responsável, justificativa e decisão.
-   Não criar nova versão apenas para registrar uma observação que não
    altere o plano; avaliar se uma nota de revisão é suficiente.
-   Quando o conteúdo do PTI mudar, criar uma nova versão.
-   Manter a versão anterior disponível para consulta.
-   A revisão não precisa ocorrer em uma periodicidade universal fixa;
    os critérios devem ser configuráveis conforme o contexto clínico.

### Etapa 8 --- Reavaliação

**Objetivo:** obter uma nova medida estruturada e compará-la com
avaliações anteriores quando isso for clinicamente apropriado.

A reavaliação deve ser registrada como nova avaliação, indicando:

-   protocolo e versão;
-   profissional e data/período;
-   resultados;
-   limitações;
-   comparação com dados anteriores comparáveis;
-   síntese clínica e recomendações.

**Regras:**

-   Não substituir os resultados da avaliação anterior.
-   Comparações devem respeitar a compatibilidade de protocolo, versão,
    escala e condições de aplicação.
-   A reavaliação pode motivar uma nova versão do PTI, mas não deve
    atualizá-lo automaticamente sem decisão profissional.
-   A ausência de reavaliação não deve apagar ou invalidar os registros
    de progresso existentes.

### Etapa 9 --- Encerramento do ciclo

**Objetivo:** finalizar formalmente o acompanhamento daquele ciclo sem
apagar o histórico.

**Estados sugeridos do ciclo:** `in_progress`, `on_hold`, `closed`.

O encerramento deve registrar:

-   responsável pelo encerramento;
-   data/hora;
-   motivo;
-   síntese final, quando aplicável;
-   situação do PTI e das metas;
-   pendências ou recomendações pertinentes.

**Regras:**

-   Um ciclo encerrado fica em modo de consulta por padrão.
-   A reabertura, se permitida, deve ser uma ação explícita, autorizada
    e auditada.
-   Para um novo período de acompanhamento, preferir criar outro ciclo
    em vez de reaproveitar um ciclo encerrado sem justificativa.
-   Encerrar o ciclo não significa excluir paciente, avaliações,
    sessões, metas ou documentos.
-   Regras de retenção, exportação, privacidade e exclusão legal devem
    ser definidas separadamente.

## 5. Visão resumida do fluxo

``` mermaid
flowchart TD
    A[Abrir ciclo clínico] --> B[Anamnese]
    B --> C[Avaliação e protocolos]
    C --> D[Síntese clínica]
    D --> E[Elaborar PTI em rascunho]
    E --> F{PTI aprovado?}
    F -- Não --> E
    F -- Sim --> G[PTI vigente]
    G --> H[Intervenções e registros de sessão]
    H --> I[Monitoramento de metas]
    I --> J{Revisar plano?}
    J -- Não --> H
    J -- Sim --> K{Precisa reavaliar?}
    K -- Sim --> L[Nova avaliação]
    L --> M[Revisar ou versionar PTI]
    K -- Não --> M
    M --> N{Continua acompanhamento?}
    N -- Sim --> G
    N -- Não --> O[Encerrar ciclo]
```

Este diagrama é um fluxo de referência. Exceções, avaliações adicionais
e etapas paralelas devem ser permitidas quando justificadas e
registradas.

## 6. Estados e transições

### Ciclo

-   `in_progress` → acompanhamento em andamento.
-   `on_hold` → acompanhamento pausado explicitamente.
-   `closed` → ciclo encerrado.

Transições devem ser validadas no backend. Não permitir que o frontend
altere diretamente estados sem autorização e regras de domínio.

### Anamnese e avaliação

-   `draft` → `in_progress` (quando aplicável) → `completed`.
-   Um registro concluído corrigido deve gerar revisão/adendo ou nova
    versão, conforme o tipo de artefato.
-   Não apagar registros históricos para corrigir dados.

### PTI

-   `draft` → `active`.
-   `active` → `superseded` quando uma nova versão é ativada.
-   `active` → `closed` quando encerrado conforme a regra definida.
-   Um PTI em rascunho pode ser descartado somente conforme política
    explícita; manter trilha de auditoria quando houver conteúdo clínico
    relevante.

A ativação do PTI deve ocorrer em transação no banco para evitar duas
versões vigentes simultaneamente em operações concorrentes.

### Sessões e medidas

-   `draft` → `completed`.
-   Correção de registro concluído gera revisão rastreável.
-   Medidas devem manter a referência ao instrumento, à meta e ao plano
    que davam contexto à coleta.

## 7. Regras transversais de negócio

1.  Validar no servidor todas as regras críticas; validações de frontend
    são apenas apoio de usabilidade.
2.  Aplicar escopo de empresa nas consultas, alterações, exclusões e
    downloads de documentos.
3.  Não confiar em `company_id`, `professional_id`, `patient_id` ou
    `cycle_id` enviados pelo navegador sem autorização e validação.
4.  Usar transações em operações compostas, como ativar nova versão de
    PTI e substituir a anterior.
5.  Manter trilha de auditoria para conclusão, revisão, ativação de PTI,
    encerramento e reabertura do ciclo.
6.  Evitar exclusão física de registros clínicos por rotinas comuns da
    aplicação.
7.  Separar valores coletados de cálculos derivados e interpretações
    clínicas.
8.  Tratar campos ausentes, não aplicáveis e resultados zero como
    situações diferentes.
9.  Garantir que relatórios e exportações respeitem as mesmas regras de
    autorização da API.
10. Não embutir itens, formulários, tabelas ou regras proprietárias de
    instrumentos clínicos sem verificar licenciamento e autorização de
    uso.

## 8. Proposta de módulos Laravel

Uma organização inicial possível:

``` text
app/
  Domain/
    ClinicalCycles/
    Anamneses/
    Assessments/
    TreatmentPlans/
    Interventions/
    ProgressTracking/
  Http/
    Controllers/Api/
    Requests/
    Resources/
  Policies/
  Models/
  Services/
```

A estrutura exata pode evoluir com o projeto. Não é necessário adotar
arquitetura excessivamente abstrata desde o início. Regras de transição,
versionamento e autorização devem, contudo, ficar centralizadas e
testáveis, em vez de espalhadas por controllers.

Possíveis recursos REST, a serem refinados conforme a implementação:

-   `GET/POST /api/clinical-cycles`
-   `GET /api/clinical-cycles/{cycle}`
-   `POST /api/clinical-cycles/{cycle}/anamneses`
-   `POST /api/clinical-cycles/{cycle}/assessments`
-   `POST /api/clinical-cycles/{cycle}/treatment-plans`
-   `POST /api/treatment-plans/{plan}/activate`
-   `POST /api/clinical-cycles/{cycle}/sessions`
-   `POST /api/clinical-cycles/{cycle}/reviews`
-   `POST /api/clinical-cycles/{cycle}/close`

Os endpoints são ilustrativos; a implementação deve padronizar verbos,
validação, autorização, respostas e tratamento de erros.

## 9. Frontend Vue.js

Telas clínicas sugeridas:

1.  **Resumo do ciclo:** status, responsável, pendências e linha do
    tempo.
2.  **Anamnese:** formulário dividido em seções, com salvamento de
    rascunho.
3.  **Avaliações:** seleção do protocolo, preenchimento dos itens e
    síntese.
4.  **PTI:** objetivos, metas, critérios, status e histórico de versões.
5.  **Sessões/intervenções:** registro da execução e medidas observadas.
6.  **Progresso:** evolução das metas, com origem e período dos dados.
7.  **Revisão/reavaliação:** histórico, decisões e criação de nova
    versão.
8.  **Encerramento:** síntese final e confirmação das pendências.

A interface deve apresentar claramente o estado de cada artefato e
impedir ações que o usuário não tenha permissão para executar. Não
duplicar no frontend a lógica de domínio como fonte de verdade.

## 10. Papel do Python

Python não é necessário para o fluxo clínico principal. Laravel deve
permanecer responsável por autenticação, autorização, persistência e
regras de negócio.

Adicionar Python apenas quando houver uma tarefa bem delimitada, por
exemplo:

-   processamento analítico de dados exportados;
-   execução de um algoritmo estatístico independente;
-   processamento assíncrono especializado.

Se necessário, o serviço Python deve ter contrato explícito,
autenticação entre serviços, validação de entrada, logs e testes. Não
enviar dados pessoais ou clínicos a serviços externos sem base legal,
avaliação de privacidade e autorização adequada. Para a primeira versão,
priorizar uma aplicação Laravel/Vue completa e testada.

## 11. Estratégia de implementação com GitHub Copilot

Usar Copilot em etapas pequenas, com contexto e critérios de aceite
explícitos.

Para cada funcionalidade:

1.  Pedir análise dos arquivos e padrões existentes antes de gerar
    código.
2.  Definir a regra de negócio e os estados permitidos.
3.  Implementar migration/model/request/policy/service/controller
    conforme a necessidade.
4.  Escrever testes automatizados antes ou junto da implementação.
5.  Revisar autorização multiempresa, transações, tratamento de erros e
    histórico.
6.  Implementar a interface Vue consumindo a API.
7.  Executar testes, análise estática e revisão manual do diff.
8.  Atualizar documentação quando houver mudança de comportamento.

Não pedir ao Copilot para implementar todo o sistema de uma vez. Não
aceitar código gerado sem compreender o fluxo de dados, as autorizações
e as consequências de cada transição.

## 12. Plano sugerido de entrega

### Fase 1 --- Fundação técnica

-   Criar Laravel e configurar ambiente.
-   Configurar Vue 3, TypeScript e Vite.
-   Configurar conexão com MySQL.
-   Configurar testes, formatação e variáveis de ambiente.
-   Documentar execução local.

### Fase 2 --- Identidade e isolamento multiempresa

-   Implementar autenticação.
-   Modelar empresa, profissional e paciente.
-   Definir policies e escopo de acesso.
-   Testar tentativas de acesso cruzado entre empresas.

### Fase 3 --- Ciclo e anamnese

-   Criar ciclo clínico.
-   Implementar estados do ciclo.
-   Criar anamnese com rascunho, conclusão e revisão rastreável.
-   Criar telas e testes.

### Fase 4 --- Avaliações

-   Definir estrutura genérica de protocolos e resultados.
-   Implementar um protocolo inicial de forma compatível com
    licenciamento.
-   Preservar versões e resultados.
-   Testar resultados ausentes, não aplicáveis e valores válidos.

### Fase 5 --- PTI e versionamento

-   Criar PTI, metas e critérios.
-   Implementar ativação transacional de versões.
-   Garantir no máximo um PTI em construção e um vigente por ciclo.
-   Testar concorrência e preservação histórica.

### Fase 6 --- Sessões e monitoramento

-   Registrar intervenções sem dependência de agenda.
-   Registrar medidas vinculadas às metas.
-   Criar visualizações de progresso com dados rastreáveis.
-   Testar cálculos e compatibilidade das medidas.

### Fase 7 --- Revisão, reavaliação e encerramento

-   Criar revisão do plano.
-   Registrar reavaliações sem sobrescrever avaliações anteriores.
-   Implementar encerramento e reabertura autorizada.
-   Testar o fluxo de ponta a ponta.

### Fase 8 --- Qualidade e portfólio

-   Revisar autorização, privacidade e logs.
-   Criar dados fictícios para demonstração.
-   Documentar decisões arquiteturais e instruções de execução.
-   Adicionar screenshots ou demonstração do fluxo, sem dados reais de
    pacientes.

## 13. Critérios de aceite do fluxo clínico

A primeira versão do fluxo será considerada funcional quando:

-   um ciclo puder ser aberto para um paciente autorizado;
-   a anamnese puder ser salva como rascunho e concluída;
-   uma avaliação puder registrar protocolo, resultados e conclusão;
-   o PTI puder ser criado, aprovado e versionado;
-   o sistema impedir estados conflitantes de PTI no mesmo ciclo;
-   sessões e medidas puderem ser registradas sem agendamento;
-   o progresso puder ser consultado sem confundir dados ausentes com
    zero;
-   uma reavaliação preservar o histórico anterior;
-   o ciclo puder ser encerrado sem apagar registros;
-   testes confirmarem que usuários de uma empresa não acessam dados de
    outra;
-   as transições críticas e correções forem auditáveis.

## 14. Decisões pendentes antes de codificar

-   Definir a especialidade clínica e os formulários realmente
    necessários.
-   Confirmar quais protocolos serão suportados na primeira versão e
    suas condições de licenciamento.
-   Definir campos obrigatórios de anamnese e critérios de conclusão da
    avaliação.
-   Definir quem pode aprovar/ativar um PTI e encerrar um ciclo.
-   Definir se o ciclo pode ter mais de um profissional atuando e como
    registrar responsáveis por cada intervenção.
-   Definir política de revisão, retenção, exportação e correção dos
    dados clínicos.
-   Definir se será permitido reabrir ciclos encerrados e sob quais
    permissões.
-   Definir requisitos de privacidade e conformidade aplicáveis,
    incluindo LGPD.

Essas decisões devem ser documentadas antes de transformar hipóteses em
regras rígidas no código.

------------------------------------------------------------------------

## Resumo

O núcleo do sistema deve seguir a sequência:

**Ciclo clínico → Anamnese → Avaliação → Síntese → PTI versionado →
Intervenções e registros → Monitoramento → Revisão/reavaliação →
Encerramento.**

O fluxo precisa ser rastreável, testável e flexível o suficiente para
representar a prática clínica real. A prioridade é concluir uma
aplicação Laravel/Vue segura e consistente; Python fica como extensão
opcional para um caso de uso posterior.