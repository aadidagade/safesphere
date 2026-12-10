import { AlertCircle, Loader2, RefreshCw } from "lucide-react";
import { Button } from "./button";

interface AsyncStatusBannerProps {
  loading?: boolean;
  error?: string | null;
  loadingLabel?: string;
  onRetry?: () => void;
}

export function AsyncStatusBanner({
  loading = false,
  error = null,
  loadingLabel = "Loading...",
  onRetry
}: AsyncStatusBannerProps) {
  if (error) {
    return (
      <div className="p-3.5 rounded-2xl border border-rose-200 bg-rose-50/80 text-rose-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
        <div className="flex items-center gap-2.5 min-w-0">
          <AlertCircle className="w-4 h-4 text-rose-600 shrink-0" />
          <span className="font-medium break-words">{error}</span>
        </div>
        {onRetry && (
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={onRetry}
            className="h-8 px-3 rounded-xl border-rose-300 bg-white hover:bg-rose-100 text-rose-800 text-xs font-semibold shrink-0 self-start sm:self-auto"
          >
            <RefreshCw className="w-3.5 h-3.5 mr-1.5" />
            Retry
          </Button>
        )}
      </div>
    );
  }

  if (loading) {
    return (
      <div className="p-3 rounded-2xl border border-border bg-white text-muted-foreground flex items-center gap-2 text-xs shadow-2xs">
        <Loader2 className="w-4 h-4 text-primary animate-spin shrink-0" />
        <span className="font-medium">{loadingLabel}</span>
      </div>
    );
  }

  return null;
}
