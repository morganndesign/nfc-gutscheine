"use client"

import { useState } from "react"
import { useRouter } from "next/navigation"
import { Loader2, Plus, Trash2 } from "lucide-react"
import { toast } from "sonner"
import { Segmented } from "@/components/common/segmented"
import { Button } from "@/components/ui/button"
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import { Switch } from "@/components/ui/switch"
import { Textarea } from "@/components/ui/textarea"
import { ApiError, errorMessage } from "@/lib/api/client"
import { useSaveProgram, type ProgramInput } from "@/lib/api/loyalty"
import type { LoyaltyProgram, LoyaltyProgramType } from "@/lib/api/types"
import { useAuth } from "@/lib/auth"
import { useT } from "@/lib/i18n"

const HEX = /^#[0-9A-Fa-f]{6}$/

type Draft = { name: string; cost: string }

/** Create a program (with its first rewards) or edit one; rewards of an existing program are edited on their own. */
export function ProgramForm({ program }: { program?: LoyaltyProgram }) {
  const t = useT()
  const router = useRouter()
  const { user } = useAuth()
  const currency = user?.restaurant?.currency ?? "EUR"
  const save = useSaveProgram()
  const [type, setType] = useState<LoyaltyProgramType>(program?.type ?? "stamps")
  const [name, setName] = useState(program?.name ?? "")
  const [description, setDescription] = useState(program?.description ?? "")
  const [stamps, setStamps] = useState(String(program?.stamps_required ?? 10))
  const [points, setPoints] = useState(String(program?.points_per_unit ?? 1))
  const [welcome, setWelcome] = useState(String(program?.welcome_bonus ?? 0))
  const [color, setColor] = useState(program?.color ?? "#1F2937")
  const [joinEnabled, setJoinEnabled] = useState(program?.join_enabled ?? true)
  const [askPhone, setAskPhone] = useState(program?.ask_phone ?? false)
  const [askBirthday, setAskBirthday] = useState(program?.ask_birthday ?? false)
  const [terms, setTerms] = useState(program?.terms ?? "")
  const [rewards, setRewards] = useState<Draft[]>([{ name: "", cost: "10" }])
  const [errors, setErrors] = useState<Record<string, string>>({})

  const int = (v: string) => (/^\d+$/.test(v.trim()) ? Number(v.trim()) : NaN)
  const stampsOk = type !== "stamps" || (int(stamps) >= 2 && int(stamps) <= 50)
  const pointsOk = type !== "points" || (int(points) >= 1 && int(points) <= 1000)
  const welcomeOk = int(welcome) >= 0 && int(welcome) <= 10000
  const rewardsOk = program !== undefined || rewards.every((r) => (r.name.trim() === "" && r.cost.trim() === "") || (r.name.trim() !== "" && int(r.cost) >= 1))
  const valid = name.trim() !== "" && stampsOk && pointsOk && welcomeOk && HEX.test(color) && rewardsOk
  const err = (key: string) => (errors[key] ? <p className="text-destructive text-xs">{errors[key]}</p> : null)

  return (
    <form method="post"
      className="space-y-6"
      onSubmit={async (e) => {
        e.preventDefault()
        if (!valid) return
        const input: ProgramInput = {
          name: name.trim(),
          description: description.trim() || null,
          welcome_bonus: int(welcome),
          // An existing program's colour is set with the Wallet design.
          ...(program ? {} : { color: color.toUpperCase() }),
          join_enabled: joinEnabled,
          ask_phone: askPhone,
          ask_birthday: askBirthday,
          terms: terms.trim() || null,
          ...(type === "stamps" ? { stamps_required: int(stamps) } : { points_per_unit: int(points) }),
        }
        if (!program) {
          input.type = type
          input.rewards = rewards.filter((r) => r.name.trim() !== "").map((r) => ({ name: r.name.trim(), cost: int(r.cost) }))
        }
        setErrors({})
        try {
          const r = await save.mutateAsync({ id: program?.id, input })
          toast.success(t(program ? "loyalty.program.saved" : "loyalty.program.created"))
          if (!program) router.replace(`/loyalty/programs/${r.data.id}`)
        } catch (error) {
          if (error instanceof ApiError && error.code === "VALIDATION_FAILED") {
            setErrors(Object.fromEntries(Object.entries(error.fieldErrors).map(([f, m]) => [f, m[0] ?? ""])))
          }
          toast.error(errorMessage(error))
        }
      }}
    >
      <Card>
        <CardContent className="space-y-5 pt-6">
          <div className="space-y-2">
            <Label>{t("loyalty.program.type")}</Label>
            {program ? (
              <p className="text-sm">
                {t(type === "stamps" ? "loyalty.type.stamps" : "loyalty.type.points")}
                <span className="text-muted-foreground block text-xs">{t("loyalty.program.typeFixed")}</span>
              </p>
            ) : (
              <>
                <Segmented
                  value={type}
                  onChange={setType}
                  label={t("loyalty.program.type")}
                  options={[
                    { value: "stamps", label: t("loyalty.type.stamps") },
                    { value: "points", label: t("loyalty.type.points") },
                  ]}
                />
                <p className="text-muted-foreground text-xs">{t(type === "stamps" ? "loyalty.program.typeStampsHint" : "loyalty.program.typePointsHint")}</p>
              </>
            )}
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="program-name">{t("loyalty.program.name")}</Label>
            <Input
              id="program-name"
              value={name}
              onChange={(e) => setName(e.target.value)}
              maxLength={120}
              placeholder={t("loyalty.program.namePlaceholder")}
              required
            />
            {err("name")}
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="program-description">{t("loyalty.program.description")}</Label>
            <Textarea id="program-description" value={description} onChange={(e) => setDescription(e.target.value)} maxLength={500} rows={2} />
            {err("description")}
          </div>

          <div className="grid gap-4 sm:grid-cols-3">
            {type === "stamps" ? (
              <div className="space-y-1.5">
                <Label htmlFor="program-stamps">{t("loyalty.program.stampsRequired")}</Label>
                <Input
                  id="program-stamps"
                  type="number"
                  inputMode="numeric"
                  min={2}
                  max={50}
                  value={stamps}
                  onChange={(e) => setStamps(e.target.value)}
                  aria-invalid={!stampsOk}
                />
                {err("stamps_required")}
              </div>
            ) : (
              <div className="space-y-1.5">
                <Label htmlFor="program-points">{t("loyalty.program.pointsPerUnit", { currency })}</Label>
                <Input
                  id="program-points"
                  type="number"
                  inputMode="numeric"
                  min={1}
                  max={1000}
                  value={points}
                  onChange={(e) => setPoints(e.target.value)}
                  aria-invalid={!pointsOk}
                />
                {err("points_per_unit")}
              </div>
            )}
            <div className="space-y-1.5">
              <Label htmlFor="program-welcome">{t("loyalty.program.welcomeBonus")}</Label>
              <Input
                id="program-welcome"
                type="number"
                inputMode="numeric"
                min={0}
                max={10000}
                value={welcome}
                onChange={(e) => setWelcome(e.target.value)}
                aria-invalid={!welcomeOk}
              />
              {err("welcome_bonus")}
            </div>
            {program ? null : (
              <div className="space-y-1.5">
                <Label htmlFor="program-color">{t("loyalty.program.color")}</Label>
                <div className="flex gap-2">
                  <input
                    type="color"
                    aria-label={t("loyalty.program.color")}
                    value={HEX.test(color) ? color : "#000000"}
                    onChange={(e) => setColor(e.target.value.toUpperCase())}
                    className="h-9 w-12 shrink-0 cursor-pointer rounded-lg border bg-transparent p-1"
                  />
                  <Input
                    id="program-color"
                    value={color}
                    maxLength={7}
                    onChange={(e) => setColor(e.target.value)}
                    className="font-mono"
                    aria-invalid={!HEX.test(color)}
                  />
                </div>
              </div>
            )}
          </div>
          <p className="text-muted-foreground -mt-2 text-xs">{t("loyalty.program.welcomeBonusHint")}</p>

          <div className="space-y-3">
            <Toggle
              id="program-join"
              label={t("loyalty.program.joinEnabled")}
              hint={t("loyalty.program.joinEnabledHint")}
              checked={joinEnabled}
              onChange={setJoinEnabled}
            />
            <Toggle id="program-phone" label={t("loyalty.program.askPhone")} checked={askPhone} onChange={setAskPhone} />
            <Toggle id="program-birthday" label={t("loyalty.program.askBirthday")} checked={askBirthday} onChange={setAskBirthday} />
          </div>

          <div className="space-y-1.5">
            <Label htmlFor="program-terms">{t("loyalty.program.terms")}</Label>
            <Textarea id="program-terms" value={terms} onChange={(e) => setTerms(e.target.value)} maxLength={2000} rows={4} />
            <p className="text-muted-foreground text-xs">{t("loyalty.program.termsHint")}</p>
            {err("terms")}
          </div>
        </CardContent>
      </Card>

      {program ? null : (
        <Card>
          <CardHeader>
            <CardTitle>{t("loyalty.program.rewards")}</CardTitle>
            <CardDescription>{t("loyalty.program.rewardsHint")}</CardDescription>
          </CardHeader>
          <CardContent className="space-y-3">
            {rewards.map((r, i) => (
              <div key={i} className="flex items-end gap-2">
                <div className="flex-1 space-y-1.5">
                  <Label htmlFor={`reward-name-${i}`}>{t("loyalty.program.rewardName")}</Label>
                  <Input
                    id={`reward-name-${i}`}
                    value={r.name}
                    maxLength={120}
                    placeholder={t("loyalty.program.rewardNamePlaceholder")}
                    onChange={(e) => setRewards(rewards.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))}
                  />
                </div>
                <div className="w-28 space-y-1.5">
                  <Label htmlFor={`reward-cost-${i}`}>{t("loyalty.program.rewardCost")}</Label>
                  <Input
                    id={`reward-cost-${i}`}
                    type="number"
                    inputMode="numeric"
                    min={1}
                    value={r.cost}
                    onChange={(e) => setRewards(rewards.map((x, j) => (j === i ? { ...x, cost: e.target.value } : x)))}
                  />
                </div>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon"
                  aria-label={t("loyalty.program.removeReward")}
                  onClick={() => setRewards(rewards.filter((_, j) => j !== i))}
                >
                  <Trash2 />
                </Button>
              </div>
            ))}
            {rewards.length < 20 ? (
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => setRewards([...rewards, { name: "", cost: type === "stamps" ? stamps : "100" }])}
              >
                <Plus /> {t("loyalty.program.addReward")}
              </Button>
            ) : null}
          </CardContent>
        </Card>
      )}

      <div className="flex justify-end">
        <Button type="submit" disabled={!valid || save.isPending}>
          {save.isPending ? <Loader2 className="animate-spin" /> : null}
          {t(program ? "loyalty.program.save" : "loyalty.program.create")}
        </Button>
      </div>
    </form>
  )
}

function Toggle({ id, label, hint, checked, onChange }: { id: string; label: string; hint?: string; checked: boolean; onChange: (v: boolean) => void }) {
  return (
    <div className="flex items-start justify-between gap-4">
      <div>
        <Label htmlFor={id}>{label}</Label>
        {hint ? <p className="text-muted-foreground text-xs">{hint}</p> : null}
      </div>
      <Switch id={id} checked={checked} onCheckedChange={onChange} />
    </div>
  )
}
