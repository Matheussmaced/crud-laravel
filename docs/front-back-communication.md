# Comunicação Front-end ↔ Back-end

Este projeto é uma **SPA sem API REST**. O Inertia.js faz a ponte entre Laravel e React: o back-end define as rotas e envia dados, o front-end renderiza componentes React com esses dados como props — sem `fetch`, `axios` ou endpoints JSON explícitos.

---

## Como o Inertia funciona

### Primeira visita (full-page)

```
Navegador → GET /dashboard
Laravel   → Inertia::render('dashboard', ['user' => ...])
Resposta  → HTML completo com os dados embutidos em JSON dentro de uma <div data-page="...">
React     → Hidrata a página, vira SPA
```

### Visitas subsequentes (SPA)

```
React/Inertia → GET /dashboard  (header: X-Inertia: true)
Laravel       → JSON { component: 'dashboard', props: {...}, url: '/dashboard' }
React         → Troca só o componente, sem recarregar a página
```

O back-end nunca sabe se é a primeira visita ou não — ele sempre chama `Inertia::render()`. O próprio Inertia detecta o header e ajusta o formato da resposta.

---

## Estrutura de uma rota completa

### 1. Rota no Laravel (`routes/web.php` ou `routes/settings.php`)

```php
// Rota simples (sem controller) — só renderiza uma página
Route::inertia('/sobre', 'sobre')->name('sobre');

// Rota com controller
Route::get('/produtos', [ProdutoController::class, 'index'])->name('produtos.index');
Route::post('/produtos', [ProdutoController::class, 'store'])->name('produtos.store');
```

### 2. Controller (`app/Http/Controllers/ProdutoController.php`)

```php
use Inertia\Inertia;
use Inertia\Response;

public function index(): Response
{
    return Inertia::render('produtos/index', [
        'produtos' => Produto::all(),
    ]);
}

public function store(ProdutoRequest $request): RedirectResponse
{
    Produto::create($request->validated());

    Inertia::flash('toast', ['type' => 'success', 'message' => 'Produto criado.']);

    return to_route('produtos.index');
}
```

> Props passadas em `Inertia::render()` chegam como props TypeScript no componente React.

### 3. Página React (`resources/js/pages/produtos/index.tsx`)

```tsx
import { Head } from '@inertiajs/react';
import type { Produto } from '@/types';

type Props = {
    produtos: Produto[];
};

export default function ProdutosIndex({ produtos }: Props) {
    return (
        <>
            <Head title="Produtos" />
            <ul>
                {produtos.map((p) => (
                    <li key={p.id}>{p.nome}</li>
                ))}
            </ul>
        </>
    );
}
```

---

## Wayfinder — rotas com type safety

O **Wayfinder** lê todas as rotas do Laravel e gera funções TypeScript automaticamente. Isso evita URLs escritas à mão no front-end.

### Gerar (ou regenerar) após mudar rotas/controllers

```bash
php artisan wayfinder:generate
```

Os arquivos gerados ficam em dois lugares:

| Origem | Pasta gerada | Uso |
|---|---|---|
| Controllers (métodos) | `resources/js/actions/App/Http/Controllers/...` | Formulários, ações |
| Named routes | `resources/js/routes/...` | Links de navegação |

### Usando nas páginas

**Navegação (Link):**

```tsx
import { dashboard } from '@/routes';
import { edit } from '@/routes/profile';
import { Link } from '@inertiajs/react';

// dashboard() retorna '/dashboard'
<Link href={dashboard()}>Ir para o dashboard</Link>

// Breadcrumb (padrão do projeto)
ProdutosIndex.layout = {
    breadcrumbs: [{ title: 'Produtos', href: dashboard() }],
};
```

**Formulário (Form):**

```tsx
import { Form } from '@inertiajs/react';
import ProdutoController from '@/actions/App/Http/Controllers/ProdutoController';

// ProdutoController.store.form() retorna { action: '/produtos', method: 'post' }
<Form {...ProdutoController.store.form()}>
    {({ processing, errors }) => (
        <>
            <input name="nome" />
            <button disabled={processing}>Salvar</button>
        </>
    )}
</Form>
```

Para métodos `PATCH`, `PUT`, `DELETE`, o Wayfinder adiciona `_method` automaticamente no form (pois HTML só suporta GET/POST):

```tsx
// ProdutoController.update.form() gera:
// { action: '/produtos/1?_method=PATCH', method: 'post' }
<Form {...ProdutoController.update.form({ query: { id: produto.id } })}>
```

---

## Layouts — como são aplicados

O arquivo `resources/js/app.tsx` define o layout automaticamente baseado no **nome da página**:

```ts
layout: (name) => {
    switch (true) {
        case name === 'welcome':         return null;            // sem layout
        case name.startsWith('auth/'):  return AuthLayout;      // layout de auth
        case name.startsWith('settings/'): return [AppLayout, SettingsLayout]; // layouts aninhados
        default:                        return AppLayout;        // layout principal
    }
},
```

Qualquer página em `resources/js/pages/produtos/` usará o `AppLayout` automaticamente (sidebar + header). Para sobrescrever o layout de uma página específica, use a propriedade estática `layout`:

```tsx
MinhaPage.layout = null; // sem layout
```

---

## Passo a passo: CRUD completo de Produtos

Este guia cria um CRUD real com todos os métodos HTTP: listar, criar, exibir, editar e deletar.

---

### Etapa 1 — Model, Migration e Factory

```bash
php artisan make:model Produto -mf --no-interaction
```

Isso cria três arquivos de uma vez: o model, a migration e a factory.

**Migration** (`database/migrations/..._create_produtos_table.php`):

```php
public function up(): void
{
    Schema::create('produtos', function (Blueprint $table) {
        $table->id();
        $table->string('nome');
        $table->text('descricao')->nullable();
        $table->decimal('preco', 10, 2);
        $table->timestamps();
    });
}
```

```bash
php artisan migrate
```

**Model** (`app/Models/Produto.php`) — use atributos PHP 8 como o `User.php` do projeto:

```php
<?php

namespace App\Models;

use Database\Factories\ProdutoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['nome', 'descricao', 'preco'])]
class Produto extends Model
{
    /** @use HasFactory<ProdutoFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'preco' => 'decimal:2',
        ];
    }
}
```

**Factory** (`database/factories/ProdutoFactory.php`):

```php
public function definition(): array
{
    return [
        'nome'      => fake()->words(3, true),
        'descricao' => fake()->sentence(),
        'preco'     => fake()->randomFloat(2, 10, 500),
    ];
}
```

---

### Etapa 2 — Form Requests (validação)

Crie dois Form Requests: um para criação, um para edição.

```bash
php artisan make:request StoreProdutoRequest --no-interaction
php artisan make:request UpdateProdutoRequest --no-interaction
```

**`app/Http/Requests/StoreProdutoRequest.php`:**

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProdutoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'nome'      => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string'],
            'preco'     => ['required', 'numeric', 'min:0'],
        ];
    }
}
```

**`app/Http/Requests/UpdateProdutoRequest.php`:** (mesmas regras, mas `sometimes` para campos opcionais na edição)

```php
public function rules(): array
{
    return [
        'nome'      => ['required', 'string', 'max:255'],
        'descricao' => ['nullable', 'string'],
        'preco'     => ['required', 'numeric', 'min:0'],
    ];
}
```

---

### Etapa 3 — Controller com todos os métodos

```bash
php artisan make:controller ProdutoController --no-interaction
```

**`app/Http/Controllers/ProdutoController.php`:**

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProdutoRequest;
use App\Http\Requests\UpdateProdutoRequest;
use App\Models\Produto;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProdutoController extends Controller
{
    // GET /produtos — lista todos
    public function index(): Response
    {
        return Inertia::render('produtos/index', [
            'produtos' => Produto::latest()->get(),
        ]);
    }

    // GET /produtos/criar — exibe o formulário de criação
    public function create(): Response
    {
        return Inertia::render('produtos/create');
    }

    // POST /produtos — salva o novo produto
    public function store(StoreProdutoRequest $request): RedirectResponse
    {
        Produto::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produto criado.']);

        return to_route('produtos.index');
    }

    // GET /produtos/{produto}/editar — exibe o formulário de edição
    public function edit(Produto $produto): Response
    {
        return Inertia::render('produtos/edit', [
            'produto' => $produto,
        ]);
    }

    // PATCH /produtos/{produto} — salva as alterações
    public function update(UpdateProdutoRequest $request, Produto $produto): RedirectResponse
    {
        $produto->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produto atualizado.']);

        return to_route('produtos.index');
    }

    // DELETE /produtos/{produto} — remove o produto
    public function destroy(Produto $produto): RedirectResponse
    {
        $produto->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Produto removido.']);

        return to_route('produtos.index');
    }
}
```

> `Produto $produto` na assinatura dos métodos é **route model binding**: o Laravel busca automaticamente o registro no banco pelo `{produto}` da URL.

---

### Etapa 4 — Registrar as rotas

Em `routes/web.php`, dentro do grupo com middleware:

```php
use App\Http\Controllers\ProdutoController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    // CRUD de produtos
    Route::get('/produtos',                [ProdutoController::class, 'index'])->name('produtos.index');
    Route::get('/produtos/criar',          [ProdutoController::class, 'create'])->name('produtos.create');
    Route::post('/produtos',               [ProdutoController::class, 'store'])->name('produtos.store');
    Route::get('/produtos/{produto}/editar', [ProdutoController::class, 'edit'])->name('produtos.edit');
    Route::patch('/produtos/{produto}',    [ProdutoController::class, 'update'])->name('produtos.update');
    Route::delete('/produtos/{produto}',   [ProdutoController::class, 'destroy'])->name('produtos.destroy');
});
```

> Você pode substituir essas 6 linhas por `Route::resource('produtos', ProdutoController::class)` — o resultado é o mesmo, mas os nomes de rota ficam em inglês (`produtos.index`, `produtos.create`, etc. continuam iguais, pois o Resource segue essa convenção).

---

### Etapa 5 — Rodar o Pint e regenerar o Wayfinder

```bash
# Formatar o PHP novo
vendor/bin/pint --dirty --format agent

# Gerar as funções TypeScript para todas as rotas e controllers novos
php artisan wayfinder:generate
```

Após isso, o Wayfinder cria automaticamente:

- `resources/js/actions/App/Http/Controllers/ProdutoController.ts` — funções para formulários
- `resources/js/routes/produtos/index.ts` — funções para links/navegação

As funções com **route model binding** recebem o ID como primeiro argumento:

```ts
// Navegação
import { index, create, edit } from '@/routes/produtos';
index()           // → '/produtos'
create()          // → '/produtos/criar'
edit(produto.id)  // → '/produtos/1/editar'

// Formulários
import ProdutoController from '@/actions/App/Http/Controllers/ProdutoController';
ProdutoController.store.form()           // → { action: '/produtos', method: 'post' }
ProdutoController.update.form(produto.id) // → { action: '/produtos/1', method: 'post' } + _method: PATCH
ProdutoController.destroy.form(produto.id) // → { action: '/produtos/1', method: 'post' } + _method: DELETE
```

---

### Etapa 6 — Tipo TypeScript

Adicione o tipo em `resources/js/types/index.ts` (o arquivo já exporta tudo de `auth.ts`, `navigation.ts`, `ui.ts` — siga o mesmo padrão criando um arquivo separado ou adicionando inline):

Crie `resources/js/types/produto.ts`:

```ts
export type Produto = {
    id: number;
    nome: string;
    descricao: string | null;
    preco: string;
    created_at: string;
    updated_at: string;
};
```

E exporte em `resources/js/types/index.ts`:

```ts
export type * from './auth';
export type * from './navigation';
export type * from './produto';  // adicione esta linha
export type * from './ui';
```

---

### Etapa 7 — Páginas React

#### `resources/js/pages/produtos/index.tsx` — Listagem

```tsx
import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/produtos';
import ProdutoController from '@/actions/App/Http/Controllers/ProdutoController';
import { Form } from '@inertiajs/react';
import type { Produto } from '@/types';

type Props = {
    produtos: Produto[];
};

export default function ProdutosIndex({ produtos }: Props) {
    return (
        <>
            <Head title="Produtos" />

            <div className="space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <Heading title="Produtos" description="Gerencie os produtos do sistema" />
                    <Button asChild>
                        <Link href={create()}>Novo produto</Link>
                    </Button>
                </div>

                <table className="w-full text-sm">
                    <thead>
                        <tr className="border-b text-left">
                            <th className="py-2">Nome</th>
                            <th className="py-2">Preço</th>
                            <th className="py-2">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        {produtos.map((produto) => (
                            <tr key={produto.id} className="border-b">
                                <td className="py-2">{produto.nome}</td>
                                <td className="py-2">R$ {produto.preco}</td>
                                <td className="flex gap-2 py-2">
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={edit(produto.id)}>Editar</Link>
                                    </Button>

                                    {/* DELETE — usa Form porque precisa enviar método HTTP DELETE */}
                                    <Form {...ProdutoController.destroy.form(produto.id)}>
                                        {({ processing }) => (
                                            <Button
                                                variant="destructive"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Remover
                                            </Button>
                                        )}
                                    </Form>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

// Adiciona breadcrumbs ao AppLayout automaticamente
ProdutosIndex.layout = {
    breadcrumbs: [{ title: 'Produtos', href: index() }],
};
```

#### `resources/js/pages/produtos/create.tsx` — Formulário de criação

```tsx
import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ProdutoController from '@/actions/App/Http/Controllers/ProdutoController';
import { create, index } from '@/routes/produtos';

export default function ProdutosCreate() {
    return (
        <>
            <Head title="Novo produto" />

            <div className="space-y-6 p-6">
                <Heading title="Novo produto" />

                {/* ProdutoController.store.form() → { action: '/produtos', method: 'post' } */}
                <Form {...ProdutoController.store.form()} className="space-y-4">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="nome">Nome</Label>
                                <Input id="nome" name="nome" placeholder="Nome do produto" />
                                <InputError message={errors.nome} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="descricao">Descrição</Label>
                                <Input id="descricao" name="descricao" placeholder="Descrição (opcional)" />
                                <InputError message={errors.descricao} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="preco">Preço</Label>
                                <Input id="preco" name="preco" type="number" step="0.01" placeholder="0,00" />
                                <InputError message={errors.preco} />
                            </div>

                            <Button disabled={processing}>Salvar</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

ProdutosCreate.layout = {
    breadcrumbs: [
        { title: 'Produtos', href: index() },
        { title: 'Novo produto', href: create() },
    ],
};
```

#### `resources/js/pages/produtos/edit.tsx` — Formulário de edição

```tsx
import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ProdutoController from '@/actions/App/Http/Controllers/ProdutoController';
import { edit, index } from '@/routes/produtos';
import type { Produto } from '@/types';

type Props = {
    produto: Produto;
};

export default function ProdutosEdit({ produto }: Props) {
    return (
        <>
            <Head title="Editar produto" />

            <div className="space-y-6 p-6">
                <Heading title="Editar produto" />

                {/*
                  ProdutoController.update.form(produto.id) gera:
                  { action: '/produtos/1', method: 'post' }
                  O Wayfinder adiciona _method=PATCH automaticamente no body.
                */}
                <Form {...ProdutoController.update.form(produto.id)} className="space-y-4">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="nome">Nome</Label>
                                <Input
                                    id="nome"
                                    name="nome"
                                    defaultValue={produto.nome}
                                    placeholder="Nome do produto"
                                />
                                <InputError message={errors.nome} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="descricao">Descrição</Label>
                                <Input
                                    id="descricao"
                                    name="descricao"
                                    defaultValue={produto.descricao ?? ''}
                                    placeholder="Descrição (opcional)"
                                />
                                <InputError message={errors.descricao} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="preco">Preço</Label>
                                <Input
                                    id="preco"
                                    name="preco"
                                    type="number"
                                    step="0.01"
                                    defaultValue={produto.preco}
                                    placeholder="0,00"
                                />
                                <InputError message={errors.preco} />
                            </div>

                            <Button disabled={processing}>Salvar alterações</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

ProdutosEdit.layout = {
    breadcrumbs: [
        { title: 'Produtos', href: index() },
        { title: 'Editar produto', href: edit(0) }, // placeholder; o href real é resolvido no servidor
    ],
};
```

---

### Etapa 8 — Testar e rodar

```bash
# Subir o ambiente completo (Laravel + Vite)
composer dev

# Ou só o build do frontend
npm run build
```

Acesse `/produtos` no navegador. O fluxo completo está funcionando.

---

### Resumo do fluxo por método HTTP

| Ação | Método | Rota | Controller | Página React |
|---|---|---|---|---|
| Listar | `GET` | `/produtos` | `index()` | `produtos/index.tsx` |
| Exibir formulário de criação | `GET` | `/produtos/criar` | `create()` | `produtos/create.tsx` |
| Salvar novo | `POST` | `/produtos` | `store()` | — (redireciona) |
| Exibir formulário de edição | `GET` | `/produtos/{produto}/editar` | `edit()` | `produtos/edit.tsx` |
| Salvar alterações | `PATCH` | `/produtos/{produto}` | `update()` | — (redireciona) |
| Remover | `DELETE` | `/produtos/{produto}` | `destroy()` | — (redireciona) |

---

## Dados compartilhados globalmente (shared props)

Além das props por página, alguns dados chegam em **todas** as páginas automaticamente via `HandleInertiaRequests` middleware (em `app/Http/Middleware/`). O mais comum é o usuário autenticado:

```tsx
import { usePage } from '@inertiajs/react';
import type { Auth } from '@/types';

const { auth } = usePage<{ auth: Auth }>().props;
// auth.user.name, auth.user.email, etc.
```

---

## Flash messages (toasts)

O back-end dispara toasts usando:

```php
Inertia::flash('toast', ['type' => 'success', 'message' => 'Salvo!']);
```

O front-end captura isso via o hook `use-flash-toast.ts`, que aciona o **Sonner** (componente `<Toaster />` no `app.tsx`). Não é necessário nenhum código extra na página para exibir o toast.
