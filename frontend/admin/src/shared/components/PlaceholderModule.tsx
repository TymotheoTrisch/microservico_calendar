import { Card } from './ui/Card';

type PlaceholderModuleProps = {
  title: string;
  description: string;
};

export function PlaceholderModule({ title, description }: PlaceholderModuleProps) {
  return (
    <Card className="border-dashed">
      <h2 className="text-base font-semibold text-ink">{title}</h2>
      <p className="mt-2 text-sm text-slate-600">{description}</p>
      <p className="mt-4 rounded-md bg-muted px-3 py-2 text-sm font-medium text-slate-700">
        Modulo em construcao. A estrutura esta pronta para receber filtros, tabelas, detalhes e acoes controladas.
      </p>
    </Card>
  );
}
