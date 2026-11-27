defmodule Billing.Totals do
  @moduledoc "Sums the lines of an invoice."

  @type t :: %__MODULE__{lines: list(integer)}
  @typep cents :: integer

  defstruct lines: []

  @doc "Adds two amounts."
  @spec add(cents, cents) :: cents
  def add(a, 0), do: a
  def add(a, b) do
    a + b
  end

  defp round(cents) when is_integer(cents), do: cents

  defmacro zero, do: 0

  defmacro __using__(_opts) do
    quote do
      def generated, do: 1
    end
  end

  defmodule Line do
    def cents(line), do: line.cents
  end
end

defprotocol Billing.Amount do
  @spec cents(t) :: integer
  def cents(amount)
end

defimpl Inspect, for: Billing.Totals do
  def inspect(totals, _opts), do: "totals"
end

defmodule Billing.Math do
  defdelegate add(a, b), to: Billing.Totals

  defimpl String.Chars do
    def to_string(_math), do: "math"
  end
end
