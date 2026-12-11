<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay\Services;

use DomainException;
use Illuminate\Support\Arr;
use professionalweb\IntegrationHub\Sendsay\SendsayOperation as Operation;

final class SendsayParameters
{
    private const CONFIRMATION = [
        'newbie_confirm' => 'newbie.confirm',
        'confirm_draft' => 'newbie.letter.confirm',
        'no_confirm_draft' => 'newbie.letter.no-confirm',
    ];

    public static function build(Operation $operation, array $input): array
    {
        $parameters = match ($operation) {
            Operation::SaveMember => self::saveMember($input),
            Operation::GetMember => self::member($input) + Arr::only($input, ['datakey', 'with_heads', 'with_stoplist', 'missing_too']),
            Operation::MemberExists => self::member($input),
            Operation::AddToGroup, Operation::RemoveFromGroup => self::group($operation, $input),
            Operation::ImportMembers => self::importMembers($input),
            Operation::SendIssue => self::sendIssue($input),
            Operation::StartSequence, Operation::PauseSequence, Operation::ResumeSequence, Operation::StopSequence => self::sequence($input),
            Operation::GetTrack => ['id' => self::identifier($input, 'track_id')],
            Operation::Statistics => self::statistics($input),
        };

        return $parameters + self::rename($input, ['request_id' => 'request.id']);
    }

    private static function identifier(array $input, string $field): string|int
    {
        $value = $input[$field] ?? null;
        if (! is_int($value) && (! is_string($value) || trim($value) === '')) {
            throw new DomainException("Для запроса Sendsay заполните поле {$field}.");
        }

        return $value;
    }

    private static function member(array $input): array
    {
        return ['email' => self::identifier($input, 'email')] + Arr::only($input, ['addr_type']);
    }

    private static function saveMember(array $input): array
    {
        $params = self::member($input) + Arr::only($input, ['source', 'if_exists', 'return_fresh_obj'])
            + self::rename($input, self::CONFIRMATION);
        $hasForm = isset($input['anketaId']) || isset($input['fields']);
        $hasObj = isset($input['obj']);
        $hasKeys = isset($input['datakey']);
        if ((int) $hasForm + (int) $hasObj + (int) $hasKeys > 1) {
            throw new DomainException('Выберите один способ записи контакта: anketaId с fields, obj или datakey.');
        }
        if ($hasKeys) {
            if (! is_array($input['datakey']) || ! array_is_list($input['datakey'])) {
                throw new DomainException('Для записи datakey нужен список операций.');
            }

            return $params + ['datakey' => $input['datakey']];
        }
        if ($hasForm) {
            $form = self::identifier($input, 'anketaId');
            if (! is_array($input['fields'] ?? null)) {
                throw new DomainException('Для анкеты Sendsay укажите объект fields.');
            }
            $input['obj'] = [$form => $input['fields']];
            $params += ['newbie.confirm' => 0];
        }
        if (isset($input['obj'])) {
            if (! is_array($input['obj'])) {
                throw new DomainException('Для obj укажите объект с анкетами Sendsay.');
            }
            $forms = [];
            foreach ($input['obj'] as $form => $answers) {
                if (! is_array($answers)) {
                    throw new DomainException('Ответы анкеты Sendsay должны быть объектом.');
                }
                $forms[$form] = (object) $answers;
            }
            $params['obj'] = (object) $forms;
        }

        return $params;
    }

    private static function group(Operation $operation, array $input): array
    {
        $add = $operation === Operation::AddToGroup;
        $params = self::member($input);
        $params['obj'] = ['-group' => (object) [self::identifier($input, 'group') => (int) $add]];
        if (! $add) {
            $params['if_exists'] = 'must';
        }

        return $params;
    }

    private static function importMembers(array $input): array
    {
        $source = self::recipientSource($input);
        $list = $source['users.list'] ?? null;
        if (is_array($list) && (! is_array($list['caption'] ?? null) || ! is_array($list['rows'] ?? null))) {
            throw new DomainException('Для импорта users_list должен содержать файл или объект с caption и rows.');
        }

        return $source + Arr::only($input, ['addr_type', 'if_exists', 'auto_group', 'separator', 'charset', 'caption'])
            + self::rename($input, self::CONFIRMATION + ['sequence_event' => 'sequence.event']);
    }

    private static function recipientSource(array $input, bool $required = true): array
    {
        $source = self::rename($input, ['users_list' => 'users.list', 'users_url' => 'users.url']);
        if ($source === [] && ! $required) {
            return [];
        }
        if (count($source) !== 1 || blank(reset($source))) {
            throw new DomainException('Укажите один источник контактов: users_list или users_url.');
        }
        if (isset($source['users.url']) && ! is_string($source['users.url'])) {
            throw new DomainException('Для users_url укажите ссылку на файл.');
        }
        if (isset($source['users.list']) && ! is_string($source['users.list']) && ! is_array($source['users.list'])) {
            throw new DomainException('Для users_list нужны данные получателей в формате строки, объекта или массива.');
        }

        return $source;
    }

    private static function sendIssue(array $input): array
    {
        $letter = $input['letter'] ?? [];
        if (! is_array($letter)) {
            throw new DomainException('Укажите объект letter или ID черновика.');
        }
        // The workflow mapper expands dotted paths. Sendsay expects literal keys such as "from.email".
        foreach (['from', 'reply', 'to', 'draft'] as $prefix) {
            if (is_array($letter[$prefix] ?? null)) {
                foreach ($letter[$prefix] as $key => $value) {
                    $letter[$prefix.'.'.$key] ??= $value;
                }
                unset($letter[$prefix]);
            }
        }
        if (isset($input['draft_id'])) {
            $letter['draft.id'] = self::identifier($input, 'draft_id');
        }
        if ($letter === []) {
            throw new DomainException('Заполните письмо или укажите ID черновика.');
        }

        $group = self::identifier($input, 'group');

        return ['group' => $group, 'sendwhen' => $input['sendwhen'] ?? 'now', 'letter' => $letter]
            + self::issueRecipients($input, $group) + Arr::only($input, ['extra', 'relink', 'weak_draft', 'care_vars'])
            + self::rename($input, ['customer_id' => 'customer.id']);
    }

    private static function issueRecipients(array $input, string|int $group): array
    {
        $source = self::recipientSource($input, required: $group === 'masssending');
        if ($group === 'masssending') {
            return $source;
        }
        if ($group !== 'personal') {
            if ($source !== []) {
                throw new DomainException('Для отправки по переданному списку получателей укажите группу masssending.');
            }

            return [];
        }
        if ($source === []) {
            return ['email' => self::identifier($input, 'email')];
        }
        if (isset($input['email']) || isset($source['users.url'])) {
            throw new DomainException('Для персонального письма укажите email или users_list с одним получателем.');
        }
        $recipients = $source['users.list'];
        if (is_array($recipients)) {
            $rows = array_is_list($recipients) ? $recipients : ($recipients['rows'] ?? null);
            if (! is_array($rows) || count($rows) !== 1) {
                throw new DomainException('Для персонального письма нужен один получатель.');
            }
        }

        return $source;
    }

    private static function statistics(array $input): array
    {
        if (empty($input['select']) || ! is_array($input['select']) || ! array_is_list($input['select'])) {
            throw new DomainException('Укажите список столбцов select для статистики Sendsay.');
        }

        return Arr::only($input, ['select', 'filter', 'order', 'first', 'skip', 'result']);
    }

    private static function sequence(array $input): array
    {
        $audience = Arr::only($input, ['email', 'list', 'group']);
        if (count($audience) !== 1 || blank(reset($audience))) {
            throw new DomainException('Для сценария укажите один из параметров email, list или group.');
        }
        if (isset($audience['list']) && (! is_array($audience['list']) || ! array_is_list($audience['list']))) {
            throw new DomainException('В поле list нужен список идентификаторов участников.');
        }

        return ['id' => self::identifier($input, 'sequence_id')] + $audience + Arr::only($input, ['addr_type']);
    }

    private static function rename(array $input, array $names): array
    {
        $params = [];
        foreach ($names as $field => $apiName) {
            $value = $input[$field] ?? Arr::get($input, $apiName);
            if ($value !== null) {
                $params[$apiName] = $value;
            }
        }

        return $params;
    }
}
