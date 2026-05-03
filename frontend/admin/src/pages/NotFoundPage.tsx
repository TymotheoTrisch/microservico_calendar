import { Link } from 'react-router-dom';
import { Card } from '../shared/components/ui/Card';

export function NotFoundPage() {
  return (
    <main className="flex min-h-screen items-center justify-center bg-muted p-4">
      <Card className="max-w-md">
        <h1 className="text-xl font-semibold text-ink">Pagina nao encontrada</h1>
        <p className="mt-2 text-sm text-slate-600">A rota solicitada nao existe no Admin Panel.</p>
        <Link className="mt-4 inline-block text-sm font-semibold text-accent" to="/admin/dashboard">
          Voltar ao dashboard
        </Link>
      </Card>
    </main>
  );
}
