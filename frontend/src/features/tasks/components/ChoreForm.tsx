import type { ReactElement } from "react";
import { useForm, useWatch } from "react-hook-form";
import { useTranslation } from "react-i18next";
import {
  type ChoreResponse,
  ScheduleType,
} from "../../../api/generated/models";
import { FormActions } from "../../../components/FormActions";

/**
 * Largest schedule_value per type. Mirrors the backend's ScheduleType::MAX_VALUE,
 * published as `x-maximum-by-schedule-type`; src/test/apiLimits.test.ts compares them.
 */
export const SCHEDULE_VALUE_MAX: Record<ScheduleType, number> = {
  interval: 365,
  fixed_weekly: 7,
  fixed_monthly: 28,
};

const SCHEDULE_TYPE_LABEL: Record<ScheduleType, string> = {
  interval: "tasks.chores.form.interval",
  fixed_weekly: "tasks.chores.form.fixedWeekly",
  fixed_monthly: "tasks.chores.form.fixedMonthly",
};

interface ChoreFormProps {
  chore?: ChoreResponse;
  onSubmit: (data: ChoreFormValues) => void;
  onCancel: () => void;
  onDelete?: () => void;
  isSubmitting: boolean;
  isDeleting?: boolean;
}

export interface ChoreFormValues {
  name: string;
  schedule_type: ScheduleType;
  schedule_value: string;
  assignee: string;
}

export function ChoreForm({
  chore,
  onSubmit,
  onCancel,
  onDelete,
  isSubmitting,
  isDeleting,
}: ChoreFormProps): ReactElement {
  const { t } = useTranslation();

  const {
    register,
    handleSubmit,
    control,
    formState: { errors },
  } = useForm<ChoreFormValues>({
    defaultValues: {
      name: chore?.name ?? "",
      schedule_type: chore?.schedule_type ?? "interval",
      schedule_value: chore?.schedule_value?.toString() ?? "7",
      assignee: chore?.assignee ?? "",
    },
  });

  const scheduleType = useWatch({ control, name: "schedule_type" });

  const onFormSubmit = (values: ChoreFormValues): void => {
    onSubmit(values);
  };

  return (
    <form onSubmit={handleSubmit(onFormSubmit)} className="space-y-4">
      <div>
        <label
          htmlFor="chore-name"
          className="block text-sm font-medium text-stone-700 mb-1"
        >
          {t("tasks.chores.form.name")}
        </label>
        <input
          id="chore-name"
          type="text"
          placeholder={t("tasks.chores.form.namePlaceholder")}
          {...register("name", {
            required: t("tasks.chores.form.nameRequired"),
          })}
          className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        />
        {errors.name && (
          <p className="mt-1 text-sm text-red-600">{errors.name.message}</p>
        )}
      </div>

      <div>
        <label
          htmlFor="chore-schedule-type"
          className="block text-sm font-medium text-stone-700 mb-1"
        >
          {t("tasks.chores.form.scheduleType")}
        </label>
        <select
          id="chore-schedule-type"
          {...register("schedule_type", {
            required: t("tasks.chores.form.scheduleTypeRequired"),
          })}
          className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        >
          {Object.values(ScheduleType).map((type) => (
            <option key={type} value={type}>
              {t(SCHEDULE_TYPE_LABEL[type])}
            </option>
          ))}
        </select>
      </div>

      <div>
        <label
          htmlFor="chore-schedule-value"
          className="block text-sm font-medium text-stone-700 mb-1"
        >
          {t("tasks.chores.form.scheduleValue")}
        </label>
        {scheduleType === "fixed_weekly" ? (
          <select
            id="chore-schedule-value"
            {...register("schedule_value", {
              required: t("tasks.chores.form.scheduleValueRequired"),
            })}
            className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
          >
            {Array.from(
              { length: SCHEDULE_VALUE_MAX.fixed_weekly },
              (_, i) => i + 1,
            ).map((day) => (
              <option key={day} value={day}>
                {t(`tasks.weekdays.${day}`)}
              </option>
            ))}
          </select>
        ) : (
          <input
            id="chore-schedule-value"
            type="number"
            min={1}
            max={SCHEDULE_VALUE_MAX[scheduleType]}
            placeholder={
              scheduleType === "fixed_monthly"
                ? t("tasks.chores.form.dayOfMonth")
                : t("tasks.chores.form.days")
            }
            {...register("schedule_value", {
              required: t("tasks.chores.form.scheduleValueRequired"),
              min: {
                value: 1,
                message: t("tasks.chores.form.scheduleValueRequired"),
              },
            })}
            className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
          />
        )}
        {errors.schedule_value && (
          <p className="mt-1 text-sm text-red-600">
            {errors.schedule_value.message}
          </p>
        )}
      </div>

      <div>
        <label
          htmlFor="chore-assignee"
          className="block text-sm font-medium text-stone-700 mb-1"
        >
          {t("tasks.chores.form.assignee")}
        </label>
        <input
          id="chore-assignee"
          type="text"
          placeholder={t("tasks.chores.form.assigneePlaceholder")}
          {...register("assignee")}
          className="w-full px-4 py-2 border border-stone-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-amber-500"
        />
      </div>

      <FormActions
        onCancel={onCancel}
        isSubmitting={isSubmitting}
        submitLabel={chore ? t("tasks.form.save") : t("tasks.form.create")}
        submittingLabel={
          chore ? t("tasks.form.saving") : t("tasks.form.creating")
        }
        onDelete={chore && onDelete ? onDelete : undefined}
        isDeleting={isDeleting}
        deleteLabel={t("tasks.form.delete")}
        deletingLabel={t("tasks.form.deleting")}
      />
    </form>
  );
}
