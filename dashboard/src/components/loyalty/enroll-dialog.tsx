"use client"

import { useEffect, useState } from "react"
import { useRouter } from "next/navigation"
import { Loader2 } from "lucide-react"
import { toast } from "sonner"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select"
import { ApiError, errorMessage } from "@/lib/api/client"
import { useEnrollGuest } from "@/lib/api/loyalty"
import type { LoyaltyProgram } from "@/lib/api/types"
import { useT } from "@/lib/i18n"

/** Staff add a guest (e.g. one without a smartphone camera at hand); the guest gets the card link by e-mail. */
export function EnrollDialog({ programs, open, onOpenChange }: { programs: LoyaltyProgram[]; open: boolean; onOpenChange: (open: boolean) => void }) {
  const t = useT()
  const router = useRouter()
  const enroll = useEnrollGuest()
  const active = programs.filter((p) => p.status === "active")
  const [programId, setProgramId] = useState("")
  const [firstName, setFirstName] = useState("")
  const [lastName, setLastName] = useState("")
  const [email, setEmail] = useState("")
  const [phone, setPhone] = useState("")
  const [errors, setErrors] = useState<Record<string, string>>({})

  useEffect(() => {
    if (open) {
      setProgramId(active[0]?.id ?? "")
      setFirstName("")
      setLastName("")
      setEmail("")
      setPhone("")
      setErrors({})
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- reset only when the dialog opens
  }, [open])

  const valid = programId !== "" && firstName.trim() !== "" && /^\S+@\S+\.\S+$/.test(email.trim())

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{t("loyalty.addMember")}</DialogTitle>
          <DialogDescription>{t("loyalty.enroll.text")}</DialogDescription>
        </DialogHeader>
        <form method="post"
          className="space-y-4"
          onSubmit={async (e) => {
            e.preventDefault()
            if (!valid) return
            try {
              const r = await enroll.mutateAsync({
                program_id: programId,
                first_name: firstName.trim(),
                last_name: lastName.trim() || undefined,
                email: email.trim(),
                phone: phone.trim() || undefined,
              })
              toast.success(t("loyalty.enroll.done"))
              onOpenChange(false)
              router.push(`/loyalty/cards/${r.data.id}`)
            } catch (err) {
              if (err instanceof ApiError && err.code === "VALIDATION_FAILED") {
                setErrors(Object.fromEntries(Object.entries(err.fieldErrors).map(([f, m]) => [f, m[0] ?? ""])))
              } else toast.error(errorMessage(err))
            }
          }}
        >
          {active.length > 1 ? (
            <div className="space-y-1.5">
              <Label htmlFor="enroll-program">{t("loyalty.enroll.program")}</Label>
              <Select value={programId} onValueChange={setProgramId}>
                <SelectTrigger id="enroll-program" className="w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {active.map((p) => (
                    <SelectItem key={p.id} value={p.id}>
                      {p.name}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
          ) : null}
          <div className="grid gap-4 sm:grid-cols-2">
            <Field id="enroll-first" label={t("loyalty.enroll.firstName")} error={errors.first_name}>
              <Input id="enroll-first" value={firstName} onChange={(e) => setFirstName(e.target.value)} maxLength={100} autoComplete="off" required />
            </Field>
            <Field id="enroll-last" label={t("loyalty.enroll.lastName")} error={errors.last_name}>
              <Input id="enroll-last" value={lastName} onChange={(e) => setLastName(e.target.value)} maxLength={100} autoComplete="off" />
            </Field>
          </div>
          <Field id="enroll-email" label={t("loyalty.enroll.email")} error={errors.email}>
            <Input id="enroll-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} maxLength={191} autoComplete="off" required />
          </Field>
          <Field id="enroll-phone" label={t("loyalty.enroll.phone")} error={errors.phone}>
            <Input id="enroll-phone" type="tel" value={phone} onChange={(e) => setPhone(e.target.value)} maxLength={40} autoComplete="off" />
          </Field>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              {t("common.cancel")}
            </Button>
            <Button type="submit" disabled={!valid || enroll.isPending}>
              {enroll.isPending ? <Loader2 className="animate-spin" /> : null}
              {t("loyalty.enroll.submit")}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: React.ReactNode }) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      {children}
      {error ? <p className="text-destructive text-xs">{error}</p> : null}
    </div>
  )
}
