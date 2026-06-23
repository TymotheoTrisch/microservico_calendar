import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { type PropsWithChildren, useState } from 'react';
import { AdminApiException } from '../../api/apiErrors';
import { AdminApiErrorDialog } from '../../shared/components/AdminApiErrorDialog';

export function QueryProvider({ children }: PropsWithChildren) {
  const [apiError, setApiError] = useState<unknown | null>(null);
  const [client] = useState(
    () =>
      new QueryClient({
        queryCache: new QueryCache({
          onError: (error) => setApiError(error),
        }),
        mutationCache: new MutationCache({
          onError: (error) => setApiError(error),
        }),
        defaultOptions: {
          queries: {
            retry: (failureCount, error) => {
              if (error instanceof AdminApiException && error.code === 'admin.invalid_api_contract') {
                return false;
              }

              return failureCount < 1;
            },
            refetchOnWindowFocus: false,
            refetchIntervalInBackground: false,
            staleTime: 30000,
            gcTime: 300000,
          },
        },
      }),
  );

  return (
    <QueryClientProvider client={client}>
      {children}
      {apiError ? <AdminApiErrorDialog error={apiError} onClose={() => setApiError(null)} /> : null}
    </QueryClientProvider>
  );
}
