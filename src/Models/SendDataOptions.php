<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Models;

use professionalweb\IntegrationHub\IntegrationHubCommon\Interfaces\Models\SubsystemOptions;
use professionalweb\IntegrationHub\Sendsay\SendsayOperation as Operation;

class SendDataOptions implements SubsystemOptions
{
    public function __construct(private readonly Operation $operation = Operation::SaveMember) {}

    public function getOptions(): array
    {
        $options = [
            'account' => ['name' => 'Код аккаунта Sendsay (основной логин)', 'type' => 'string'],
            'apikey' => ['name' => 'API-ключ Sendsay', 'type' => 'password'],
        ];
        $defaults = ['addr_type', 'anketaId', 'if_exists', 'newbie_confirm', 'group', 'draft_id', 'sendwhen', 'sequence_id'];
        $fields = $this->getAvailableFields();
        foreach (array_intersect_key($fields, array_flip($defaults)) as $field => $label) {
            $options[$field] = ['name' => $label, 'type' => 'string'];
        }
        if ($this->operation === Operation::Statistics) {
            foreach (['select', 'filter', 'order', 'result'] as $field) {
                $options[$field] = ['name' => $fields[$field], 'type' => 'list'];
            }
        }

        return $options;
    }

    public function getAvailableFields(): array
    {
        $member = ['email' => 'Идентификатор контакта (email, телефон или ID)', 'addr_type' => 'Тип идентификатора'];
        $source = ['users_list' => 'Данные получателей', 'users_url' => 'Ссылка на файл получателей'];
        $confirmation = ['newbie_confirm' => 'Подтверждение нового email (1 или 0)',
            'confirm_draft' => 'ID письма с подтверждением', 'no_confirm_draft' => 'ID письма без подтверждения'];

        return match ($this->operation) {
            Operation::SaveMember => $member + [
                'anketaId' => 'Код анкеты', 'fields' => 'Ответы на вопросы анкеты',
                'obj' => 'Анкеты и списки контакта', 'datakey' => 'Операции над ключами данных',
                'if_exists' => 'Режим обновления существующего контакта', 'source' => 'IP исходного запроса',
                'return_fresh_obj' => 'Вернуть обновлённые данные (1 или 0)',
            ] + $confirmation,
            Operation::GetMember => $member + [
                'datakey' => 'Ключ, список ключей или *', 'with_stoplist' => 'Включить стоп-листы',
                'with_heads' => 'Включить связанные идентификаторы', 'missing_too' => 'Включить сведения об удалённом контакте',
            ],
            Operation::MemberExists => $member,
            Operation::AddToGroup, Operation::RemoveFromGroup => $member + ['group' => 'Код списка'],
            Operation::ImportMembers => $source + [
                'addr_type' => 'Тип идентификатора', 'if_exists' => 'Режим обновления существующего контакта',
                'auto_group' => 'Список для импортируемых контактов', 'separator' => 'Разделитель CSV',
                'charset' => 'Кодировка файла', 'caption' => 'Описание колонок файла',
                'sequence_event' => 'Учитывать импорт в триггерных сценариях (1 или 0)',
            ] + $confirmation,
            Operation::SendIssue => [
                'group' => 'Код списка, personal или masssending', 'email' => 'Получатель персонального письма',
                'draft_id' => 'ID или алиас черновика', 'letter' => 'Содержание и параметры письма',
                'sendwhen' => 'Время отправки (now или дата по Москве)', 'extra' => 'Данные персонализации',
                'relink' => 'Отслеживать переходы (1 или 0)', 'weak_draft' => 'Переопределить поля черновика (1 или 0)',
                'care_vars' => 'Обязательные переменные письма', 'customer_id' => 'Внешний идентификатор получателя',
            ] + $source,
            Operation::StartSequence, Operation::PauseSequence, Operation::ResumeSequence, Operation::StopSequence => $member + ['sequence_id' => 'ID сценария', 'list' => 'Список идентификаторов', 'group' => 'Код списка или сегмента'],
            Operation::GetTrack => ['track_id' => 'ID задания Sendsay'],
            Operation::Statistics => [
                'select' => 'Столбцы и агрегаты, например count(deliv.member.email)', 'filter' => 'Условия выборки',
                'order' => 'Сортировка', 'first' => 'Количество строк', 'skip' => 'Пропустить строк',
                'result' => 'Способы получения отчёта, например [{"type":"save","filename":"delivery","format":"csv"}]',
            ],
        } + ['request_id' => 'Идентификатор запроса (для повтора используйте тот же ID)'];
    }

    public function getAvailableOutFields(): array
    {
        $tracking = ['track_id' => 'ID задания для проверки статуса'];

        return match ($this->operation) {
            Operation::SaveMember => ['sendsay' => 'Результат записи контакта', 'sendsay.newbie' => '1 — новый контакт, 0 — обновлён',
                'sendsay.obj' => 'Обновлённые анкеты', 'sendsay.member' => 'Идентификаторы контакта', 'sendsay.warnings' => 'Предупреждения'],
            Operation::GetMember => ['obj' => 'Анкеты контакта', 'datakey' => 'Запрошенные значения', 'missing' => 'Контакт удалён'],
            Operation::MemberExists => ['exists' => 'Наличие контакта (null при неверном адресе)', 'list' => 'Результат по адресу'],
            Operation::AddToGroup, Operation::RemoveFromGroup => ['newbie' => 'Признак создания контакта'],
            Operation::ImportMembers, Operation::SendIssue, Operation::StartSequence, Operation::PauseSequence,
            Operation::ResumeSequence, Operation::StopSequence => $tracking,
            Operation::GetTrack => $tracking + ['status' => 'Код состояния задания', 'obj' => 'Подробности и результат задания'],
            Operation::Statistics => $tracking + ['list' => 'Строки отчёта в порядке select'],
        } + ($this->operation === Operation::SaveMember ? [] : ['warnings' => 'Предупреждения Sendsay']);
    }
}
