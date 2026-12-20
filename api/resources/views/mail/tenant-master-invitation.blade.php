<p>Olá, {{ $name }}.</p>
<p>{{ $tenantName ? $tenantName.' já está configurada.' : 'Sua empresa já está configurada.' }} Use o link abaixo para definir sua senha e acessar o painel:</p>
<p><a href="{{ $url }}">Definir minha senha</a></p>
<p>Este convite expira em 7 dias e só pode ser utilizado uma vez.</p>
