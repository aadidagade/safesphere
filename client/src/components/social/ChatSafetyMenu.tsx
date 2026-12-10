import React from "react";
import { Flag, Ban, HelpCircle, AlertTriangle, ShieldAlert } from "lucide-react";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger
} from "@/components/ui/dropdown-menu";

interface ChatSafetyMenuProps {
  partnerName: string;
  onOpenReport: () => void;
  onBlockUser: () => void;
  onOpenHelp: () => void;
  onOpenSos: () => void;
  onOpenSafetyHub?: () => void;
  children: React.ReactNode;
}

export function ChatSafetyMenu({
  partnerName,
  onOpenReport,
  onBlockUser,
  onOpenHelp,
  onOpenSos,
  onOpenSafetyHub,
  children
}: ChatSafetyMenuProps) {
  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        {children}
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-56 p-1.5 rounded-xl shadow-lg border-border bg-white">
        <div className="px-3 py-1.5 text-xs font-semibold text-muted-foreground uppercase tracking-wider">
          Options · {partnerName}
        </div>
        {onOpenSafetyHub && (
          <DropdownMenuItem
            onClick={onOpenSafetyHub}
            className="flex items-center gap-2.5 px-3 py-2 text-sm font-bold text-primary bg-indigo-50/70 hover:bg-indigo-100 rounded-lg cursor-pointer transition-colors mb-1"
          >
            <ShieldAlert className="w-4 h-4 text-primary" />
            <span>Open Safety Hub</span>
          </DropdownMenuItem>
        )}
        <DropdownMenuItem
          onClick={onOpenReport}
          className="flex items-center gap-2.5 px-3 py-2 text-sm text-foreground hover:bg-muted rounded-lg cursor-pointer transition-colors"
        >
          <Flag className="w-4 h-4 text-amber-600" />
          <span>Report this user</span>
        </DropdownMenuItem>
        <DropdownMenuItem
          onClick={onBlockUser}
          className="flex items-center gap-2.5 px-3 py-2 text-sm text-foreground hover:bg-muted rounded-lg cursor-pointer transition-colors"
        >
          <Ban className="w-4 h-4 text-muted-foreground" />
          <span>Block user</span>
        </DropdownMenuItem>
        <DropdownMenuItem
          onClick={onOpenHelp}
          className="flex items-center gap-2.5 px-3 py-2 text-sm text-foreground hover:bg-muted rounded-lg cursor-pointer transition-colors"
        >
          <HelpCircle className="w-4 h-4 text-indigo-600" />
          <span>Safety help & tips</span>
        </DropdownMenuItem>
        
        <DropdownMenuSeparator className="my-1.5 bg-border" />
        
        <DropdownMenuItem
          onClick={onOpenSos}
          className="flex items-center gap-2.5 px-3 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 rounded-lg cursor-pointer transition-colors"
        >
          <AlertTriangle className="w-4 h-4 text-rose-600 animate-pulse" />
          <span>Emergency SOS</span>
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
