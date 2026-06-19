export type JobRecord = Record<string, unknown>;

export type AccountOption = {
  id: string;
  email: string;
};

export type SummaryTone = 'neutral' | 'success' | 'warning' | 'danger';
