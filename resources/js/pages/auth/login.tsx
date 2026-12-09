import { LoginForm } from '@/components/login-form';

type LoginPageProps = {
    canResetPassword?: boolean;
    status?: string;
};

export default function LoginPage(props: LoginPageProps) {
  return <LoginForm {...props} />;
}
