import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { type PropsWithChildren, useState } from 'react';
import { AdminApiException } from '../../api/apiErrors';

export function QueryProvider({ children }: PropsWithChildren) {
  const [client] = useState(
    () =>
      new QueryClient({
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

  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}
