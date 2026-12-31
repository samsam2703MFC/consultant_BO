<?php
namespace App\Services\User;

use App\Core\Security\Passwords;
use App\Exceptions\CustomException;
use App\Repositories\User\UserRepository;
use App\Services\Organization\PageAccessService;

class UserService
{
    private UserRepository $userRepository;
    
    public function __construct(
        UserRepository $userRepository,
        private PageAccessService $access
    )
    {
        $this->userRepository = $userRepository;
    }

    /** $passwordRequired = false przy edycji: puste hasło = bez zmiany ; $exceptId = edytowany użytkownik (login unikalny). */
    public function validate($data, bool $passwordRequired = true, ?int $exceptId = null)
    {
        $errors = [];

        if(empty($data['name']))
        {
            $errors['name'] = "Wprowadź imię";
        }
        if(empty($data['surname']))
        {
            $errors['surname'] = "Wprowadź nazwisko";
        }
        if(empty($data['displayed_name']))
        {
            $errors['displayed_name'] = "Wprowadź nazwę wyświetlaną";
        }
        if(empty($data['email']))
        {
            $errors['email'] = "Email jest wymagany";
        }else
            if(!filter_var($data['email'],FILTER_VALIDATE_EMAIL))
            {
                $errors['email'] = "Email jest nieprawidłowy";
            }
        // [457] Audit UX (D-33) : telefon opcjonalny (konto biurowe bez telefonu służbowego).
        if(empty($data['login']))
        {
            $errors['login'] = "Login jest wymagany";
        }
        else if($this->loginTaken((string) $data['login'], $exceptId))
        {
            $errors['login'] = "Ten login ma już inny użytkownik";
        }
        if($passwordRequired && empty($data['password']))
        {
            $errors['password'] = "Hasło jest wymagane";
        }
        else if($passwordRequired && mb_strlen((string) $data['password']) < 8)
        {
            $errors['password'] = "Hasło : co najmniej 8 znaków";
        }
        if(empty($data['permission']) || $data['permission'] === "-1")
        {
            $errors['permission'] = "Wybierz uprawnienia";
        }

        return $errors;
    }

    public function loginTaken(string $login, ?int $exceptId = null): bool
    {
        $row = $this->userRepository->first(['login' => trim($login)]);
        return !empty($row) && (int) ($row['id'] ?? 0) !== (int) $exceptId;
    }

    public function getAll()
    {
        return $this->userRepository->findAll();
    }

    public function getById($id)
    {
        return $this->userRepository->first(['id' => $id]);
    }

    public function insert($data)
    {
        return $this->userRepository->insert($this->hashPassword($data));
    }

    public function update($id, $data)
    {
        // Puste pole hasła w edycji: obecne hasło zostaje.
        if (empty($data['password'])) {
            unset($data['password']);
        }
        return $this->userRepository->update($id, $this->hashPassword($data));
    }

    /** Mot de passe saisi → bcrypt (une valeur déjà chiffrée n'est jamais chiffrée deux fois). */
    private function hashPassword(array $data): array
    {
        if (isset($data['password']) && $data['password'] !== '' && !Passwords::isHash((string) $data['password'])) {
            $data['password'] = Passwords::forStorage((string) $data['password']);
        }
        return $data;
    }

    /** Dlaczego tego konta nie można usunąć (null = można) : własne konto, ostatni administrator. */
    public function deleteRefusal(int $id, ?int $actorId): ?string
    {
        if ($actorId !== null && $id === $actorId) return 'Nie można usunąć własnego konta. Poproś innego administratora.';
        if (!$this->access->isAdmin($id)) return null;
        foreach ($this->getAll() as $u) {
            if ((int) $u['id'] !== $id && $this->access->isAdmin((int) $u['id'])) return null;
        }
        return 'To jedyny administrator ERP : bez niego nikt nie zmieni ustawień ani dostępów. Najpierw nadaj rolę administratora innej osobie.';
    }

    public function delete($id, ?int $actorId = null)
    {
        $refusal = $this->deleteRefusal((int) $id, $actorId);
        if ($refusal !== null) throw new CustomException($refusal, 'errors', 409);
        return $this->userRepository->delete($id);
    }
}