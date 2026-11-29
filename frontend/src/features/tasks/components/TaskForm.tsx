import type { ReactElement } from "react";
import { useForm } from "react-hook-form";
import { useTranslation } from "react-i18next";
import type { TaskPriority, TaskResponse } from "../../../api/generated/models";
import { FormActions } from "../../../components/FormActions";
import { Input, Select } from "../../../components/ui/controls";
import { Field } from "../../../components/ui/Field";

interface TaskFormProps {
  task?: TaskResponse;
  onSubmit: (data: TaskFormValues) => void;
  onCancel: () => void;
  onDelete?: () => void;
  isSubmitting: boolean;
  isDeleting?: boolean;
}

export interface TaskFormValues {
  name: string;
  due_date: string;
  priority: TaskPriority;
}

export function TaskForm({
  task,
  onSubmit,
  onCancel,
  onDelete,
  isSubmitting,
  isDeleting,
}: TaskFormProps): ReactElement {
  const { t } = useTranslation();

  const {
    register,
    handleSubmit,
    formState: { errors },
  } = useForm<TaskFormValues>({
    defaultValues: {
      name: task?.name ?? "",
      due_date: task?.due_date ?? "",
      priority: task?.priority ?? "medium",
    },
  });

  const onFormSubmit = (values: TaskFormValues): void => {
    onSubmit(values);
  };

  return (
    <form onSubmit={handleSubmit(onFormSubmit)} className="space-y-4">
      <Field
        id="task-name"
        label={t("tasks.items.form.name")}
        error={errors.name?.message}
      >
        <Input
          type="text"
          placeholder={t("tasks.items.form.namePlaceholder")}
          {...register("name", {
            required: t("tasks.items.form.nameRequired"),
          })}
        />
      </Field>

      <Field id="task-due-date" label={t("tasks.items.form.dueDate")}>
        <Input type="date" {...register("due_date")} />
      </Field>

      <Field id="task-priority" label={t("tasks.items.form.priority")}>
        <Select {...register("priority")}>
          <option value="low">{t("tasks.items.priority.low")}</option>
          <option value="medium">{t("tasks.items.priority.medium")}</option>
          <option value="high">{t("tasks.items.priority.high")}</option>
        </Select>
      </Field>

      <FormActions
        onCancel={onCancel}
        isSubmitting={isSubmitting}
        submitLabel={task ? t("tasks.form.save") : t("tasks.form.create")}
        submittingLabel={
          task ? t("tasks.form.saving") : t("tasks.form.creating")
        }
        onDelete={task && onDelete ? onDelete : undefined}
        isDeleting={isDeleting}
        deleteLabel={t("tasks.form.delete")}
        deletingLabel={t("tasks.form.deleting")}
      />
    </form>
  );
}
