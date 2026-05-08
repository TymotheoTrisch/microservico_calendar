import { Card } from '../../shared/components/ui/Card';

export function LoadingState({ label = 'Carregando dados...' }: { label?: string }) {
  return <Card className="text-sm text-slate-600">{label}</Card>;
}

export function ErrorState({ message }: { message: string }) {
  return <Card className="border-red-200 bg-red-50 text-sm text-danger">{message}</Card>;
}

export function EmptyState({ message }: { message: string }) {
  return <Card className="text-sm text-slate-600">{message}</Card>;
}
