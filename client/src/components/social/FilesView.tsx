import { useState } from "react";
import { toast } from "sonner";
import {
  FileText,
  Search,
  Download,
  Eye,
  Upload,
  FolderOpen,
  Filter,
  CheckCircle2,
  Trash2,
  Lock,
  ShieldAlert
} from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from "@/components/ui/select";
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter
} from "@/components/ui/dialog";
import { AsyncStatusBanner } from "@/components/ui/AsyncStatusBanner";
import { SharedFileItem, useSocialState } from "@/contexts/SocialStateContext";

type FileCategory = "pdf" | "ppt" | "image" | "doc" | "other";
type FileVisibility = "circle" | "shared_friends" | "private";

export function FilesView() {
  const { currentUser, files, shareFile, downloadFile, deleteFile, sectionStatus, retrySection } = useSocialState();
  const [search, setSearch] = useState("");
  const [selectedFilter, setSelectedFilter] = useState<string>("all");
  const [previewFile, setPreviewFile] = useState<SharedFileItem | null>(null);
  const [shareOpen, setShareOpen] = useState(false);
  const [pickedFile, setPickedFile] = useState<File | null>(null);
  const [fileName, setFileName] = useState("");
  const [fileCourse, setFileCourse] = useState("General Study");
  const [fileType, setFileType] = useState<FileCategory>("pdf");
  const [fileSize, setFileSize] = useState("250 KB");
  const [visibility, setVisibility] = useState<FileVisibility>("circle");
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [deletingId, setDeletingId] = useState<string | null>(null);

  const handleLocalFilePick = (e: React.ChangeEvent<HTMLInputElement>) => {
    const picked = e.target.files?.[0];
    if (!picked) return;
    if (picked.size > 10 * 1024 * 1024) {
      toast.error("File exceeds the 10 MB SafeSphere upload limit.");
      e.target.value = "";
      return;
    }
    setPickedFile(picked);
    setFileName(picked.name);
    const kb = Math.max(1, Math.round(picked.size / 1024));
    setFileSize(kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`);
    const ext = picked.name.split(".").pop()?.toLowerCase() || "";
    if (ext === "pdf") setFileType("pdf");
    else if (ext === "ppt" || ext === "pptx") setFileType("ppt");
    else if (["png", "jpg", "jpeg", "gif", "webp"].includes(ext)) setFileType("image");
    else if (["doc", "docx", "txt", "md"].includes(ext)) setFileType("doc");
    else setFileType("other");
  };

  const handleShareSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!pickedFile && !fileName.trim()) {
      toast.error("Please select a file from your device or enter a file name.");
      return;
    }
    setIsSubmitting(true);
    try {
      const ok = await shareFile({
        file: pickedFile || undefined,
        name: (pickedFile?.name || fileName).trim(),
        course: fileCourse.trim() || "General Study",
        type: fileType,
        size: fileSize.trim() || "250 KB",
        visibility
      });
      if (ok) {
        setPickedFile(null);
        setFileName("");
        setFileCourse("General Study");
        setFileType("pdf");
        setFileSize("250 KB");
        setVisibility("circle");
        setShareOpen(false);
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleDownload = async (file: SharedFileItem) => {
    if (!file.hasBinary) {
      toast.info(`"${file.name}" is a metadata entry without an uploaded file binary.`);
      return;
    }
    await downloadFile(file.id, file.name);
  };

  const handleDelete = async (file: SharedFileItem) => {
    setDeletingId(file.id);
    try {
      const ok = await deleteFile(file.id);
      if (ok && previewFile?.id === file.id) {
        setPreviewFile(null);
      }
    } finally {
      setDeletingId(null);
    }
  };

  const filteredFiles = files.filter(f => {
    const matchSearch =
      f.name.toLowerCase().includes(search.toLowerCase()) ||
      f.uploader.toLowerCase().includes(search.toLowerCase()) ||
      f.course.toLowerCase().includes(search.toLowerCase());
    if (selectedFilter === "all") return matchSearch;
    return matchSearch && f.type === selectedFilter;
  });

  return (
    <div className="w-full max-w-5xl mx-auto px-4 sm:px-6 py-6 space-y-6">
      <AsyncStatusBanner
        loading={sectionStatus.files.loading}
        error={sectionStatus.files.error}
        loadingLabel="Loading shared files..."
        onRetry={() => {
          void retrySection("files");
        }}
      />

      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-extrabold text-foreground">Creations & Shared Files</h1>
          <p className="text-sm text-muted-foreground mt-0.5">
            Safe media, projects, creative drawings, and shared files in your circle.
          </p>
        </div>

        <Button
          onClick={() => setShareOpen(true)}
          className="rounded-xl bg-primary hover:bg-primary/90 text-white font-semibold text-xs h-10 px-4 gap-2 self-start sm:self-auto"
        >
          <Upload className="w-4 h-4" />
          Share New File
        </Button>
      </div>

      {/* Search & Filter Bar */}
      <div className="flex flex-col md:flex-row md:items-center gap-3">
        <div className="relative flex-1 w-full min-w-0">
          <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
          <Input
            placeholder="Search files, projects, or friends..."
            value={search}
            onChange={e => setSearch(e.target.value)}
            className="pl-9 h-10 rounded-full border-border bg-white text-sm"
          />
        </div>

        <div className="flex flex-wrap items-center gap-1.5 w-full md:w-auto shrink-0">
          <Filter className="w-3.5 h-3.5 text-muted-foreground mr-0.5 shrink-0" />
          {["all", "pdf", "ppt", "image", "doc"].map(category => (
            <button
              key={category}
              onClick={() => setSelectedFilter(category)}
              className={`px-3 py-1.5 rounded-full text-xs font-semibold uppercase tracking-wider transition-colors whitespace-nowrap ${
                selectedFilter === category
                  ? "bg-primary text-white"
                  : "bg-white border border-border text-muted-foreground hover:bg-muted"
              }`}
            >
              {category}
            </button>
          ))}
        </div>
      </div>

      {/* File Cards Grid */}
      {filteredFiles.length === 0 ? (
        <div className="bg-white border border-border rounded-2xl p-12 text-center space-y-2 col-span-full">
          <FolderOpen className="w-10 h-10 text-muted-foreground/40 mx-auto" />
          <h3 className="font-bold text-sm text-foreground">No files found</h3>
          <p className="text-xs text-muted-foreground">
            {search ? "No files match your search criteria." : "No creations or shared files have been added yet."}
          </p>
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {filteredFiles.map(file => {
            const isOwner = Boolean(file.isOwner || (file.ownerId && file.ownerId === currentUser.id));
            return (
              <div
                key={file.id}
                className="bg-white border border-border rounded-2xl p-4 shadow-2xs hover:border-primary/40 transition-all space-y-3"
              >
                <div className="flex items-start gap-3">
                  <div className="w-12 h-12 rounded-xl bg-indigo-50 border border-indigo-100 text-primary flex items-center justify-center shrink-0">
                    <FileText className="w-6 h-6" />
                  </div>
                  <div className="flex-1 min-w-0">
                    <h3 className="font-bold text-sm text-foreground truncate">{file.name}</h3>
                    <div className="text-xs text-muted-foreground mt-0.5">
                      Shared by <span className="text-foreground font-medium">{file.uploader}</span>
                    </div>
                    <div className="flex items-center flex-wrap gap-2 mt-1">
                      <span className="text-[11px] font-semibold text-primary bg-indigo-50 px-2 py-0.5 rounded-md">
                        {file.course}
                      </span>
                      <span className="text-[11px] text-muted-foreground">
                        {file.size} · {file.time}
                      </span>
                      {file.visibility === "private" && (
                        <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-600 bg-slate-100 px-1.5 py-0.5 rounded">
                          <Lock className="w-2.5 h-2.5" />
                          Private
                        </span>
                      )}
                    </div>
                  </div>
                </div>

                <div className="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-border/60">
                  {isOwner && (
                    <Button
                      variant="ghost"
                      size="sm"
                      disabled={deletingId === file.id}
                      onClick={() => void handleDelete(file)}
                      className="rounded-xl h-8 text-xs text-rose-600 hover:text-rose-700 hover:bg-rose-50 font-medium gap-1 px-2.5 mr-auto"
                    >
                      <Trash2 className="w-3.5 h-3.5" />
                      {deletingId === file.id ? "Removing..." : "Delete"}
                    </Button>
                  )}
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => setPreviewFile(file)}
                    className="rounded-xl h-8 text-xs border-border hover:bg-muted text-foreground font-medium gap-1.5 px-3"
                  >
                    <Eye className="w-3.5 h-3.5" />
                    Quick Preview
                  </Button>
                  <Button
                    size="sm"
                    onClick={() => void handleDownload(file)}
                    className="rounded-xl h-8 text-xs bg-muted hover:bg-muted/80 text-foreground font-medium gap-1.5 px-3"
                  >
                    <Download className="w-3.5 h-3.5" />
                    Download
                  </Button>
                </div>
              </div>
            );
          })}
        </div>
      )}

      {/* Preview Dialog */}
      {previewFile && (
        <div className="fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 shadow-2xl border border-border animate-in zoom-in-95">
            <div className="flex items-center justify-between gap-3">
              <div className="flex items-center gap-2 min-w-0">
                <FolderOpen className="w-5 h-5 text-primary shrink-0" />
                <h3 className="font-bold text-base text-foreground truncate">{previewFile.name}</h3>
              </div>
              <button
                onClick={() => setPreviewFile(null)}
                className="text-xs text-muted-foreground hover:text-foreground font-bold shrink-0"
              >
                ✕ Close
              </button>
            </div>

            <div className="border border-border/80 rounded-xl p-6 bg-muted/20 text-center space-y-3">
              <FileText className="w-12 h-12 text-primary/60 mx-auto" />
              <div className="text-sm font-semibold text-foreground">
                Protected Private File Storage
              </div>
              <p className="text-xs text-muted-foreground max-w-xs mx-auto">
                {previewFile.course} · {previewFile.size}
                {previewFile.mimeType ? ` · ${previewFile.mimeType}` : ""}
              </p>
              {previewFile.scanConfigured ? (
                <div className="inline-flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full font-medium">
                  <CheckCircle2 className="w-3.5 h-3.5" />
                  Malware Scan: {previewFile.scanStatus || "clean"}
                </div>
              ) : (
                <div className="inline-flex items-center gap-1.5 text-xs text-amber-800 bg-amber-50 px-2.5 py-1 rounded-full font-medium">
                  <ShieldAlert className="w-3.5 h-3.5" />
                  Stored privately · No antivirus scanner configured
                </div>
              )}
            </div>

            <div className="flex justify-end gap-2">
              <Button
                variant="outline"
                onClick={() => setPreviewFile(null)}
                className="rounded-xl text-xs h-9"
              >
                Close Preview
              </Button>
              <Button
                onClick={() => {
                  void handleDownload(previewFile);
                }}
                className="rounded-xl bg-primary text-white text-xs h-9 gap-1.5"
              >
                <Download className="w-3.5 h-3.5" />
                Download File
              </Button>
            </div>
          </div>
        </div>
      )}

      {/* Share / Upload New File Dialog */}
      <Dialog open={shareOpen} onOpenChange={setShareOpen}>
        <DialogContent className="sm:max-w-md p-6 rounded-2xl bg-white border-border shadow-xl">
          <DialogHeader>
            <DialogTitle className="text-lg font-bold text-foreground">Share Creation or Study File</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleShareSubmit} className="space-y-4">
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-foreground">Select file to upload securely (Max 10 MB)</label>
              <input
                type="file"
                accept=".pdf,.png,.jpg,.jpeg,.webp,.gif,.txt,.md,.doc,.docx,.ppt,.pptx"
                onChange={handleLocalFilePick}
                className="w-full text-xs text-muted-foreground file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primary/10 file:text-primary"
              />
              <p className="text-[11px] text-muted-foreground">
                Allowed: PDF, PNG, JPG, WEBP, GIF, TXT, MD, DOC, DOCX, PPT, PPTX.
              </p>
            </div>
            <div className="space-y-1.5">
              <label className="text-xs font-semibold text-foreground">Display File Name</label>
              <Input
                value={fileName}
                onChange={e => setFileName(e.target.value)}
                placeholder="e.g. Science_Lab_Report.pdf"
                className="h-9 text-sm"
                required={!pickedFile}
                disabled={Boolean(pickedFile)}
              />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-foreground">Subject / Course</label>
                <Input
                  value={fileCourse}
                  onChange={e => setFileCourse(e.target.value)}
                  placeholder="e.g. Science"
                  className="h-9 text-sm"
                />
              </div>
              <div className="space-y-1.5">
                <label className="text-xs font-semibold text-foreground">Sharing Visibility</label>
                <Select
                  value={visibility}
                  onValueChange={val => setVisibility(val as FileVisibility)}
                >
                  <SelectTrigger className="w-full h-9 rounded-md bg-white text-sm">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="circle">SafeSphere Circle</SelectItem>
                    <SelectItem value="shared_friends">Approved Friends Only</SelectItem>
                    <SelectItem value="private">Private (Only Me)</SelectItem>
                  </SelectContent>
                </Select>
              </div>
            </div>
            <DialogFooter className="flex justify-end gap-2 pt-2">
              <Button
                type="button"
                variant="outline"
                onClick={() => setShareOpen(false)}
                className="rounded-xl text-xs h-9"
              >
                Cancel
              </Button>
              <Button
                type="submit"
                disabled={isSubmitting}
                className="rounded-xl bg-primary text-white text-xs h-9 px-4"
              >
                {isSubmitting ? "Uploading..." : pickedFile ? "Upload & Share File" : "Share Reference"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
